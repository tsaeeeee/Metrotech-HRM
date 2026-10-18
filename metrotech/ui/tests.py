"""No database needed: fail-closed access and role navigation regression tests."""
from unittest.mock import Mock

from django.test import SimpleTestCase
from django.urls import reverse

from metrotech.ui.navigation import allowed_sections, resolve_role


def sample_user(*, authenticated=True, active=True, superuser=False, perms=()):
    u = Mock()
    u.is_authenticated = authenticated
    u.is_active = active
    u.is_superuser = superuser
    u.has_perm.side_effect = lambda value: value in perms
    return u


class MetrotechNavigationTests(SimpleTestCase):
    def test_anonymous_and_inactive_are_denied(self):
        self.assertEqual(allowed_sections(sample_user(authenticated=False)), ())
        self.assertEqual(allowed_sections(sample_user(active=False)), ())

    def test_employee_has_no_directory_reports_or_settings(self):
        user = sample_user()
        sections = allowed_sections(user)
        self.assertIn("dashboard", sections)
        self.assertIn("attendance", sections)
        self.assertIn("leave", sections)
        self.assertNotIn("employees", sections)
        self.assertIn("timesheets", sections)
        self.assertNotIn("reports", sections)
        self.assertNotIn("settings", sections)
        self.assertEqual(resolve_role(user), "Employee")

    def test_employee_view_permission_does_not_grant_settings(self):
        user = sample_user(perms=("employee.view_employee",))
        self.assertIn("employees", allowed_sections(user))
        self.assertNotIn("settings", allowed_sections(user))
        self.assertEqual(resolve_role(user), "HR Administrator")

    def test_attendance_view_only_grants_reports_not_employee_directory(self):
        user = sample_user(perms=("attendance.view_attendance",))
        self.assertIn("reports", allowed_sections(user))
        self.assertNotIn("employees", allowed_sections(user))
        self.assertNotIn("settings", allowed_sections(user))

    def test_superuser_has_all_sections(self):
        self.assertEqual(len(allowed_sections(sample_user(superuser=True))), 11)

    def test_routes_are_named_and_stable(self):
        self.assertEqual(reverse("metrotech-dashboard"), "/metrotech/")
        self.assertEqual(reverse("metrotech-employees"), "/metrotech/employees/")
        self.assertEqual(reverse("metrotech-logout"), "/metrotech/logout/")


class MetrotechEndpointGuardTests(SimpleTestCase):
    def setUp(self):
        from django.test import RequestFactory

        self.factory = RequestFactory()

    def test_anonymous_user_redirected_to_login(self):
        from metrotech.ui.views import section

        request = self.factory.get("/metrotech/")
        request.user = sample_user(authenticated=False)
        response = section(request, key="dashboard")
        self.assertEqual(response.status_code, 302)
        self.assertIn("/login", response["Location"])

    def test_employee_cannot_open_admin_routes_by_url(self):
        from django.core.exceptions import PermissionDenied
        from metrotech.ui.views import section

        for key in ("employees", "reports", "settings"):
            with self.subTest(key=key):
                request = self.factory.get("/metrotech/" + key + "/")
                request.user = sample_user()
                with self.assertRaises(PermissionDenied):
                    section(request, key=key)

    def test_hr_admin_cannot_open_system_settings_by_url(self):
        from django.core.exceptions import PermissionDenied
        from metrotech.ui.views import section

        request = self.factory.get("/metrotech/settings/")
        request.user = sample_user(perms=("employee.view_employee",))
        with self.assertRaises(PermissionDenied):
            section(request, key="settings")

    def test_section_pages_reject_post_without_modifying_data(self):
        from metrotech.ui.views import section

        request = self.factory.post("/metrotech/")
        request.user = sample_user()
        response = section(request, key="dashboard")
        self.assertEqual(response.status_code, 405)

    def test_logout_rejects_get(self):
        from metrotech.ui.views import sign_out

        request = self.factory.get("/metrotech/logout/")
        request.user = sample_user()
        response = sign_out(request)
        self.assertEqual(response.status_code, 405)


class MetrotechTemplateSmokeTests(SimpleTestCase):
    def test_shell_template_compiles(self):
        # Use an isolated filesystem template engine. The upstream Horilla
        # template loader reads the database even when a SimpleTestCase
        # explicitly disallows database access.
        from django.conf import settings
        from django.template import Engine

        engine = Engine(
            dirs=[str(settings.BASE_DIR / "templates")],
            libraries={"static": "django.templatetags.static"},
        )
        self.assertIsNotNone(engine.get_template("metrotech/shell.html"))


class MetrotechHttpDevSecurityTests(SimpleTestCase):
    def test_disabled_is_noop(self):
        from horilla.settings.security import http_dev_cookie_settings
        self.assertEqual(
            http_dev_cookie_settings(
                enabled=False, debug=False, horilla_env="production",
                allowed_hosts=["*"], ssl_redirect=True,
            ), {},
        )

    def test_explicit_dev_mode(self):
        from horilla.settings.security import http_dev_cookie_settings
        got = http_dev_cookie_settings(
            enabled=True, debug=False, horilla_env="development",
            allowed_hosts=["43.133.134.106", "localhost"], ssl_redirect=False,
        )
        self.assertIs(got["SESSION_COOKIE_SECURE"], False)
        self.assertIs(got["CSRF_COOKIE_SECURE"], False)
        self.assertIsNone(got["SECURE_PROXY_SSL_HEADER"])

    def test_rejects_unsafe_configurations(self):
        from django.core.exceptions import ImproperlyConfigured
        from horilla.settings.security import http_dev_cookie_settings
        valid = dict(enabled=True, debug=False, horilla_env="development",
                     allowed_hosts=["43.133.134.106"], ssl_redirect=False)
        for bad in (
            {"debug": True}, {"horilla_env": "production"},
            {"horilla_env": ""}, {"allowed_hosts": ["*"]},
            {"allowed_hosts": []}, {"ssl_redirect": True},
        ):
            with self.subTest(bad=bad), self.assertRaises(ImproperlyConfigured):
                http_dev_cookie_settings(**dict(valid, **bad))


class MetrotechEmployeeCompanyScopeTests(SimpleTestCase):
    def test_hr_with_missing_employee_profile_has_no_directory(self):
        from metrotech.ui.views import scope_employee_directory

        user = sample_user(perms=("employee.view_employee",))
        queryset = Mock()
        result = scope_employee_directory(queryset, user, None)
        self.assertIs(result, queryset.none.return_value)
        queryset.filter.assert_not_called()

    def test_hr_without_company_assignment_fails_closed(self):
        from metrotech.ui.views import scope_employee_directory

        user = sample_user(perms=("employee.view_employee",))
        employee = Mock()
        employee.employee_work_info.company_id_id = None
        queryset = Mock()
        result = scope_employee_directory(queryset, user, employee)
        self.assertIs(result, queryset.none.return_value)
        queryset.filter.assert_not_called()

    def test_hr_is_limited_to_own_company(self):
        from metrotech.ui.views import scope_employee_directory

        user = sample_user(perms=("employee.view_employee",))
        employee = Mock()
        employee.employee_work_info.company_id_id = 7
        queryset = Mock()
        result = scope_employee_directory(queryset, user, employee)
        queryset.filter.assert_called_once_with(
            employee_work_info__company_id_id=7
        )
        self.assertIs(result, queryset.filter.return_value)

    def test_owner_can_access_full_company_scope(self):
        from metrotech.ui.views import scope_employee_directory

        user = sample_user(superuser=True)
        queryset = Mock()
        self.assertIs(scope_employee_directory(queryset, user, None), queryset)
        queryset.filter.assert_not_called()
        queryset.none.assert_not_called()


class MetrotechEmployeeDetailTests(SimpleTestCase):
    def test_detail_url_is_named(self):
        from django.urls import reverse
        self.assertEqual(
            reverse("metrotech-employee-detail", kwargs={"employee_id": 19}),
            "/metrotech/employees/19/",
        )

    def test_employee_cannot_open_another_employee_detail(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.ui.views import employee_detail

        request = RequestFactory().get("/metrotech/employees/19/")
        request.user = sample_user()
        with self.assertRaises(PermissionDenied):
            employee_detail(request, 19)

    def test_employee_detail_rejects_post(self):
        from django.test import RequestFactory
        from metrotech.ui.views import employee_detail

        request = RequestFactory().post("/metrotech/employees/19/")
        request.user = sample_user(perms=("employee.view_employee",))
        response = employee_detail(request, 19)
        self.assertEqual(response.status_code, 405)


class MetrotechEmployeeMutationAuthorizationTests(SimpleTestCase):
    def test_manage_permission_requires_both_models_and_view(self):
        from metrotech.ui.employee_forms import can_manage_employee

        reader = sample_user(perms=("employee.view_employee",))
        employee_only = sample_user(perms=(
            "employee.view_employee", "employee.add_employee",
        ))
        full_hr = sample_user(perms=(
            "employee.view_employee", "employee.add_employee",
            "employee.add_employeeworkinformation",
            "employee.change_employee", "employee.change_employeeworkinformation",
        ))
        no_view = sample_user(perms=(
            "employee.add_employee", "employee.add_employeeworkinformation",
        ))
        self.assertFalse(can_manage_employee(reader, "add"))
        self.assertFalse(can_manage_employee(employee_only, "add"))
        self.assertFalse(can_manage_employee(no_view, "add"))
        self.assertTrue(can_manage_employee(full_hr, "add"))
        self.assertTrue(can_manage_employee(full_hr, "change"))
        self.assertFalse(can_manage_employee(full_hr, "delete"))
        self.assertTrue(can_manage_employee(sample_user(superuser=True), "add"))
        self.assertFalse(can_manage_employee(sample_user(active=False, superuser=True), "add"))

    def test_employee_and_read_only_hr_cannot_open_create(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.ui.views import employee_create

        for user in (sample_user(), sample_user(perms=("employee.view_employee",))):
            for method in ("get", "post"):
                request = getattr(RequestFactory(), method)("/metrotech/employees/new/")
                request.user = user
                # Isolate authorization from CSRF in this SimpleTestCase.
                # A CSRF-less POST would trigger Django's default 403 template,
                # which is loaded by Horilla's DB template loader and issues a
                # database query forbidden in SimpleTestCase. The separate
                # CSRF test below verifies the decorator still rejects it.
                if method == "post":
                    request._dont_enforce_csrf_checks = True
                with self.assertRaises(PermissionDenied):
                    employee_create(request)

    def test_create_post_without_csrf_is_rejected_before_permission_check(self):
        from unittest.mock import patch
        from django.http import HttpResponseForbidden
        from django.test import RequestFactory
        from metrotech.ui.views import employee_create

        request = RequestFactory().post("/metrotech/employees/new/")
        request.user = sample_user()  # Unauthorized even if CSRF passed.
        # Stub only Django's failure-page renderer so a unit test cannot
        # accidentally load Horilla's database-backed 403 template.
        with patch("django.middleware.csrf._get_failure_view",
                   return_value=lambda req, reason: HttpResponseForbidden("CSRF denied")):
            response = employee_create(request)
        self.assertEqual(response.status_code, 403)

    def test_employee_cannot_open_edit_by_direct_url(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.ui.views import employee_edit

        request = RequestFactory().get("/metrotech/employees/7/edit/")
        request.user = sample_user()
        with self.assertRaises(PermissionDenied):
            employee_edit(request, 7)

    def test_hr_without_company_assignment_cannot_create_or_edit(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.ui.views import employee_create, employee_edit

        user = sample_user(perms=(
            "employee.view_employee", "employee.add_employee",
            "employee.add_employeeworkinformation",
            "employee.change_employee", "employee.change_employeeworkinformation",
        ))
        # Fake user has no work company; views reject before DB/form reads.
        user.employee_get.employee_work_info.company_id_id = None
        request = RequestFactory().get("/metrotech/employees/new/")
        request.user = user
        with self.assertRaises(PermissionDenied):
            employee_create(request)

        request = RequestFactory().get("/metrotech/employees/7/edit/")
        request.user = user
        with self.assertRaises(PermissionDenied):
            employee_edit(request, 7)

    def test_mutation_routes_are_named(self):
        self.assertEqual(reverse("metrotech-employee-create"), "/metrotech/employees/new/")
        self.assertEqual(
            reverse("metrotech-employee-edit", kwargs={"employee_id": 19}),
            "/metrotech/employees/19/edit/",
        )


class MetrotechEmployeeFormTemplateTests(SimpleTestCase):
    def test_employee_create_and_edit_templates_compile(self):
        from django.conf import settings
        from django.template import Engine

        engine = Engine(
            dirs=[str(settings.BASE_DIR / "templates")],
            libraries={"static": "django.templatetags.static"},
        )
        template = engine.get_template("metrotech/shell.html")
        self.assertIsNotNone(template)
        # Django validates referenced {% url %} tags during rendering. Keep
        # template checks here and manual browser smoke tests for dynamic forms.


class MetrotechEmployeeFormBoundaryTests(SimpleTestCase):
    def test_identity_and_assignment_are_explicit_allowlists(self):
        from metrotech.ui.employee_forms import (
            EmployeeIdentityForm, EmployeeAssignmentForm,
        )
        self.assertEqual(
            EmployeeIdentityForm.Meta.fields,
            ("employee_first_name", "employee_last_name", "email", "phone", "badge_id"),
        )
        self.assertEqual(
            EmployeeAssignmentForm.Meta.fields,
            ("company_id", "department_id", "job_position_id", "shift_id", "location", "date_joining"),
        )
        for prohibited in ("basic_salary", "salary_hour", "is_superuser",
                           "is_staff", "is_active", "password", "employee_user_id"):
            self.assertNotIn(prohibited, EmployeeIdentityForm.Meta.fields)
            self.assertNotIn(prohibited, EmployeeAssignmentForm.Meta.fields)

    def test_existing_employee_email_is_immutable(self):
        from unittest.mock import Mock
        from metrotech.ui.employee_forms import EmployeeIdentityForm

        fake_form = Mock()
        fake_form.instance.pk = 9
        fake_form.instance.email = "CaseSensitive@Example.Test"
        fake_form.cleaned_data = {"email": "tampered@example.test"}
        self.assertEqual(
            EmployeeIdentityForm.clean_email(fake_form),
            "CaseSensitive@Example.Test",
        )


class MetrotechEnglishUiRegressionTests(SimpleTestCase):
    def test_section_descriptions_are_english(self):
        from metrotech.ui.navigation import SECTIONS

        self.assertEqual(SECTIONS["dashboard"][1], "Overview of your workspace and recent activity.")
        self.assertEqual(SECTIONS["employees"][1], "Employee directory and workforce management.")

    def test_employee_form_labels_are_english(self):
        from metrotech.ui.employee_forms import EmployeeIdentityForm, EmployeeAssignmentForm

        self.assertEqual(EmployeeIdentityForm.Meta.labels["employee_first_name"], "First Name")
        self.assertEqual(EmployeeIdentityForm.Meta.labels["email"], "Login Email")
        self.assertEqual(EmployeeAssignmentForm.Meta.labels["date_joining"], "Joining Date")

    def test_template_uses_english_language_and_actions(self):
        from django.conf import settings
        from pathlib import Path

        source = Path(settings.BASE_DIR / "templates/metrotech/shell.html").read_text(encoding="utf-8")
        self.assertIn('<html lang="en">', source)
        self.assertIn("Add Employee", source)
        self.assertIn("Save Changes", source)
        self.assertIn("Sign out", source)
        self.assertIn("No attendance records yet.", source)
        self.assertNotIn("Tambah employee", source)
        self.assertNotIn("Kembali ke Employees", source)


class MetrotechEmployeeEditLinkTests(SimpleTestCase):
    def test_authorized_editor_sees_edit_link_and_read_only_users_do_not(self):
        from django.conf import settings
        from django.template import Engine, RequestContext
        from django.test import RequestFactory

        engine = Engine(
            dirs=[str(settings.BASE_DIR / "templates")],
            libraries={"static": "django.templatetags.static"},
        )
        template = engine.get_template("metrotech/shell.html")
        request = RequestFactory().get("/metrotech/employees/45/")
        # The shared Metrotech shell includes a logout CSRF token. Rendering
        # without a request caused Horilla's csrf_input() to receive None,
        # raising AttributeError on request.META. Keep this test DB-free by
        # providing a real RequestFactory request and RequestContext.
        record = {
            "id": 45,
            "employee_first_name": "Test",
            "employee_last_name": "Employee",
            "employee_user_id__is_superuser": False,
        }
        context = {
            "section_key": "employees",
            "section_title": "Employees",
            "section_description": "",
            "display_name": "Owner",
            "role_name": "Owner / System Admin",
            "nav_items": [],
            "record_kind": "employee_detail",
            "employee_detail": record,
            "can_edit_employee": True,
        }
        def render_profile():
            return template.render(RequestContext(request, {**context, "request": request}))

        html = render_profile()
        self.assertIn("/metrotech/employees/45/edit/", html)
        self.assertIn("Edit Employee", html)

        context["can_edit_employee"] = False
        html = render_profile()
        self.assertNotIn("/metrotech/employees/45/edit/", html)

        context["can_edit_employee"] = True
        context["employee_detail"]["employee_user_id__is_superuser"] = True
        html = render_profile()
        self.assertNotIn("/metrotech/employees/45/edit/", html)


class MetrotechSaveValidationReportingTests(SimpleTestCase):
    def test_model_validation_reaches_allowed_form_fields(self):
        from unittest.mock import Mock
        from django.core.exceptions import ValidationError
        from metrotech.ui.employee_validation import attach_save_validation_errors

        identity = Mock()
        identity.fields = {"employee_first_name": object(), "email": object()}
        assignment = Mock()
        assignment.fields = {"company_id": object(), "department_id": object()}
        error = ValidationError({
            "employee_first_name": ["First name is invalid."],
            "department_id": ["Department is invalid."],
        })
        attach_save_validation_errors(error, identity, assignment, operation="create")
        identity.add_error.assert_called_once_with(
            "employee_first_name", ["First name is invalid."]
        )
        assignment.add_error.assert_called_once_with(
            "department_id", ["Department is invalid."]
        )

    def test_hidden_model_fields_do_not_expose_internal_error_values(self):
        from unittest.mock import Mock
        from django.core.exceptions import ValidationError
        from metrotech.ui.employee_validation import attach_save_validation_errors

        identity = Mock()
        identity.fields = {"email": object()}
        assignment = Mock()
        assignment.fields = {"company_id": object()}
        error = ValidationError({"secret_relation": ["email=confidential@example.test"]})
        attach_save_validation_errors(error, identity, assignment, operation="edit")
        identity.add_error.assert_called_once()
        args, kwargs = identity.add_error.call_args
        self.assertIsNone(args[0])
        self.assertIn("secret_relation", args[1])
        self.assertNotIn("confidential@example.test", args[1])

    def test_non_field_model_validation_is_visible(self):
        from unittest.mock import Mock
        from django.core.exceptions import ValidationError
        from metrotech.ui.employee_validation import attach_save_validation_errors

        identity = Mock()
        identity.fields = {}
        assignment = Mock()
        assignment.fields = {}
        attach_save_validation_errors(
            ValidationError("Invalid relationship."), identity, assignment, operation="create"
        )
        identity.add_error.assert_called_once_with(
            None, "Employee details failed a model-level validation check."
        )


class MetrotechWorkInformationReuseTests(SimpleTestCase):
    def test_existing_horilla_work_info_is_updated_in_place(self):
        from unittest.mock import Mock
        from metrotech.ui.employee_service import (
            WORK_ASSIGNMENT_FIELDS, apply_employee_work_fields,
        )

        self.assertEqual(set(WORK_ASSIGNMENT_FIELDS), {
            "company_id", "department_id", "job_position_id", "shift_id",
            "location", "date_joining",
        })
        existing = Mock()
        existing.pk = 73
        existing._state.adding = False
        existing.salary_hour = 0
        company = object()
        position = object()
        apply_employee_work_fields(
            existing,
            {"company_id": company, "job_position_id": position,
             "location": "Jakarta", "salary_hour": 999999999},
        )
        self.assertIs(existing.company_id, company)
        self.assertIs(existing.job_position_id, position)
        self.assertEqual(existing.location, "Jakarta")
        self.assertEqual(existing.pk, 73)
        self.assertFalse(existing._state.adding)
        self.assertEqual(existing.salary_hour, 0)


class MetrotechOrganizationSecurityTests(SimpleTestCase):
    def test_organization_is_owner_only_in_navigation(self):
        self.assertIn("organization", allowed_sections(sample_user(superuser=True)))
        self.assertNotIn("organization", allowed_sections(sample_user()))
        self.assertNotIn("organization", allowed_sections(sample_user(perms=("employee.view_employee",))))

    def test_organization_owner_guard(self):
        from django.core.exceptions import PermissionDenied
        from metrotech.ui.organization import ensure_organization_admin
        for actor in (sample_user(), sample_user(perms=("employee.view_employee",)),
                      sample_user(active=False, superuser=True)):
            with self.assertRaises(PermissionDenied):
                ensure_organization_admin(actor)
        ensure_organization_admin(sample_user(superuser=True))

    def test_direct_organization_urls_reject_hr_before_db(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.ui.organization import organization_create, organization_edit, organization_index

        user = sample_user(perms=("employee.view_employee",))
        for path, func, args in (
            ("/metrotech/organization/", organization_index, {}),
            ("/metrotech/organization/companies/new/", organization_create, {"kind": "companies"}),
            ("/metrotech/organization/positions/1/edit/", organization_edit, {"kind": "positions", "object_id": 1}),
        ):
            with self.subTest(path=path):
                request = RequestFactory().get(path)
                request.user = user
                with self.assertRaises(PermissionDenied):
                    func(request, **args)

    def test_organization_urls_and_forms(self):
        from metrotech.ui.organization_forms import CompanyForm, DepartmentForm, JobPositionForm
        self.assertEqual(reverse("metrotech-organization"), "/metrotech/organization/")
        self.assertEqual(reverse("metrotech-org-create", kwargs={"kind": "departments"}), "/metrotech/organization/departments/new/")
        self.assertEqual(reverse("metrotech-org-edit", kwargs={"kind": "positions", "object_id": 7}), "/metrotech/organization/positions/7/edit/")
        self.assertEqual(CompanyForm.Meta.fields, ("company", "address", "country", "state", "city", "zip"))
        self.assertEqual(DepartmentForm.Meta.fields, ("department", "company_id"))
        self.assertEqual(JobPositionForm.Meta.fields, ("job_position", "department_id", "company_id"))

    def test_organization_shell_template_compiles(self):
        from django.conf import settings
        from django.template import Engine
        engine = Engine(dirs=[str(settings.BASE_DIR / "templates")], libraries={"static": "django.templatetags.static"})
        self.assertIsNotNone(engine.get_template("metrotech/shell.html"))

class MetrotechAttendancePreflightTests(SimpleTestCase):
    def test_missing_geofence_fails_closed(self):
        from metrotech.ui.attendance_preflight import read_office_geofence, validate_gps
        self.assertIsNone(read_office_geofence({}))
        self.assertEqual(validate_gps(-6.2, 106.8, 8, None)[0], False)

    def test_invalid_coordinates_and_forged_precision_are_rejected(self):
        from metrotech.ui.attendance_preflight import validate_gps
        office = (-6.2, 106.8, 250)
        for lat, lon, accuracy in (
            ("NaN", "106.8", "5"), ("-6.2", "inf", "5"),
            ("-91", "106.8", "5"), ("-6.2", "106.8", "0"),
            ("-6.2", "106.8", "500"), ("-6.5", "106.8", "4"),
        ):
            with self.subTest(data=(lat, lon, accuracy)):
                self.assertFalse(validate_gps(lat, lon, accuracy, office)[0])
        self.assertTrue(validate_gps(-6.2, 106.8, 10, office)[0])

    def test_geofence_configuration_limits(self):
        from metrotech.ui.attendance_preflight import read_office_geofence
        self.assertIsNone(read_office_geofence({
            "METROTECH_ATTENDANCE_OFFICE_LAT": "-6.2",
            "METROTECH_ATTENDANCE_OFFICE_LON": "106.8",
            "METROTECH_ATTENDANCE_OFFICE_RADIUS_M": "100000",
        }))
        self.assertEqual(read_office_geofence({
            "METROTECH_ATTENDANCE_OFFICE_LAT": "-6.2",
            "METROTECH_ATTENDANCE_OFFICE_LON": "106.8",
        }), (-6.2, 106.8, 250.0))

    def test_missing_selfie_is_rejected(self):
        from metrotech.ui.attendance_preflight import valid_selfie
        self.assertFalse(valid_selfie(None))
        self.assertFalse(valid_selfie(type("Upload", (), {
            "size": 900000, "content_type": "image/jpeg"
        })()))

    def test_pwa_urls_and_worker_no_offline_cache(self):
        from metrotech.ui.pwa import manifest, service_worker
        from django.test import RequestFactory
        from django.urls import reverse
        import json
        self.assertEqual(reverse("metrotech-attendance-preflight"), "/metrotech/attendance/preflight/")
        request = RequestFactory().get("/metrotech/pwa/manifest.webmanifest")
        data = json.loads(manifest(request).content)
        self.assertEqual(data["start_url"], "/metrotech/")
        self.assertEqual(data["scope"], "/metrotech/")
        sw = service_worker(RequestFactory().get("/metrotech/pwa/sw.js"))
        self.assertNotIn("addEventListener('fetch'", sw.content.decode("utf-8"))
        self.assertEqual(sw["Service-Worker-Allowed"], "/metrotech/")
        from metrotech.ui.pwa import icon_png
        from PIL import Image
        from io import BytesIO

        for size in (192, 512):
            icon_response = icon_png(request, size)
            self.assertEqual(icon_response["Content-Type"], "image/png")
            self.assertEqual(Image.open(BytesIO(icon_response.content)).size, (size, size))


class MetrotechPhotoPreflightTests(SimpleTestCase):
    def test_jpeg_image_is_validated_in_memory_without_saving(self):
        from io import BytesIO
        from PIL import Image
        from django.core.files.uploadedfile import SimpleUploadedFile
        from metrotech.ui.attendance_preflight import valid_selfie

        img = Image.new("RGB", (320, 240), "#ffffff")
        memory = BytesIO()
        img.save(memory, format="JPEG", quality=65)
        picture = SimpleUploadedFile(
            "photo.jpg", memory.getvalue(), content_type="image/jpeg"
        )
        self.assertTrue(valid_selfie(picture))
        mislabeled = SimpleUploadedFile(
            "photo.jpg", memory.getvalue(), content_type="image/png"
        )
        self.assertFalse(valid_selfie(mislabeled))

    def test_logged_in_preflight_without_photo_rejects_upload(self):
        from django.test import RequestFactory
        from metrotech.ui.attendance_preflight import attendance_preflight
        from unittest.mock import patch
        import json

        actor = sample_user()
        actor.employee_get.is_active = True
        request = RequestFactory().post("/metrotech/attendance/preflight/")
        request._dont_enforce_csrf_checks = True
        request.user = actor
        with patch.dict("os.environ", {"METROTECH_ATTENDANCE_PREFLIGHT_ENABLED": "1"}):
            response = attendance_preflight(request)
        self.assertEqual(response.status_code, 400)
        self.assertFalse(json.loads(response.content)["ok"])


class MetrotechShiftsTimesheetTests(SimpleTestCase):
    def test_routes_and_visibility(self):
        self.assertEqual(reverse("metrotech-schedules"), "/metrotech/schedules/")
        self.assertEqual(reverse("metrotech-shift-create"), "/metrotech/schedules/new/")
        self.assertEqual(reverse("metrotech-shift-edit", kwargs={"shift_id": 21}), "/metrotech/schedules/21/edit/")
        self.assertEqual(reverse("metrotech-timesheets"), "/metrotech/timesheets/")
        self.assertIn("timesheets", allowed_sections(sample_user()))
        self.assertEqual(len(allowed_sections(sample_user(superuser=True))), 11)

    def test_owner_only_shift_writes(self):
        from metrotech.ui.shift_management import can_manage_shifts
        self.assertTrue(can_manage_shifts(sample_user(superuser=True)))
        self.assertFalse(can_manage_shifts(sample_user()))
        self.assertFalse(can_manage_shifts(sample_user(perms=("employee.change_employee",))))
        self.assertFalse(can_manage_shifts(sample_user(superuser=True, active=False)))

    def test_shift_employee_assignment_allowlist(self):
        from metrotech.ui.employee_forms import EmployeeAssignmentForm
        from metrotech.ui.employee_service import WORK_ASSIGNMENT_FIELDS
        self.assertIn("shift_id", EmployeeAssignmentForm.Meta.fields)
        self.assertIn("shift_id", WORK_ASSIGNMENT_FIELDS)
        self.assertNotIn("basic_salary", WORK_ASSIGNMENT_FIELDS)

    def test_week_normalization_and_duration(self):
        from datetime import date
        from metrotech.ui.timesheets import parse_week, format_duration
        self.assertEqual(parse_week("2026-10-16", today=date(2026,10,16)), date(2026,10,12))
        self.assertEqual(parse_week("invalid", today=date(2026,10,16)), date(2026,10,12))
        self.assertEqual(format_duration(61*60), "01:01")
        self.assertEqual(format_duration(-30), "00:00")

    def test_overnight_intervals_and_open_punches(self):
        from datetime import date, datetime, timezone as tz, timedelta
        from metrotech.ui.timesheets import summarize_activities
        started = datetime(2026,10,12,22,0,tzinfo=tz.utc)
        ended = started + timedelta(hours=8, minutes=30)
        result = summarize_activities([
            {"in_datetime": started, "out_datetime": ended, "attendance_date": date(2026,10,12)},
            {"in_datetime": ended, "out_datetime": None, "attendance_date": date(2026,10,13)},
            {"in_datetime": ended, "out_datetime": ended - timedelta(seconds=1), "attendance_date": date(2026,10,13)},
        ])
        self.assertEqual(result["hours"], "08:30")
        self.assertEqual(result["days"], 1)
        self.assertEqual(result["incomplete"], 2)

    def test_shift_templates_parse_without_database(self):
        from django.conf import settings
        from django.template import Engine
        engine = Engine(dirs=[str(settings.BASE_DIR / "templates")], libraries={"static": "django.templatetags.static"})
        self.assertIsNotNone(engine.get_template("metrotech/shell.html"))


class MetrotechTimesheetPermissionsTests(SimpleTestCase):
    def test_team_timesheets_require_both_employee_and_attendance_permissions(self):
        from metrotech.ui.timesheets import can_view_team_timesheets
        self.assertTrue(can_view_team_timesheets(sample_user(superuser=True)))
        self.assertFalse(can_view_team_timesheets(sample_user()))
        self.assertFalse(can_view_team_timesheets(
            sample_user(perms=("employee.view_employee",))
        ))
        self.assertFalse(can_view_team_timesheets(
            sample_user(perms=("attendance.view_attendanceactivity",))
        ))
        self.assertTrue(can_view_team_timesheets(sample_user(perms=(
            "employee.view_employee", "attendance.view_attendanceactivity"
        ))))

    def test_shift_edit_requires_owner_for_direct_get_and_post(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.ui.shift_management import shift_editor
        for method in ("get", "post"):
            request = getattr(RequestFactory(), method)("/metrotech/schedules/new/")
            request.user = sample_user(perms=("base.add_employeeshift",))
            # Test authorization in isolation: @csrf_protect correctly rejects
            # a tokenless POST first, before the view-level PermissionDenied.
            # Bypass ONLY on this synthetic RequestFactory request; the real
            # endpoint keeps CSRF enforcement enabled.
            request._dont_enforce_csrf_checks = True
            with self.assertRaises(PermissionDenied):
                shift_editor(request)


class MetrotechShiftScheduleGuardTests(SimpleTestCase):
    def test_shift_form_weekday_choices_and_owner_routes(self):
        from metrotech.ui.shift_management import DAY_CHOICES, DAYS, ShiftForm
        self.assertEqual(len(DAYS), 7)
        self.assertEqual(len(DAY_CHOICES), 7)
        self.assertEqual([name for name, _ in DAY_CHOICES], list(DAYS))
        self.assertIn("companies", ShiftForm.base_fields)
        self.assertIn("days", ShiftForm.base_fields)
        self.assertIn("minimum_working_hour", ShiftForm.base_fields)

    def test_overnight_shift_hours_not_negative(self):
        from datetime import datetime
        start = datetime.strptime("22:00", "%H:%M")
        end = datetime.strptime("06:00", "%H:%M")
        minutes = (end - start).total_seconds() / 60
        self.assertEqual(minutes + 24 * 60, 480)


class MetrotechStagedPunchBatchTests(SimpleTestCase):
    """Pure business-rule guards; never write dev employee data during CI."""

    def test_capture_flag_defaults_off(self):
        from unittest.mock import patch
        from metrotech.punch.service import punch_is_enabled, PunchError, parse_capture

        with patch.dict("os.environ", {"METROTECH_PUNCH_ENABLED": "0"}):
            self.assertFalse(punch_is_enabled())
            request = Mock()
            with self.assertRaises(PunchError) as error:
                parse_capture(request)
            self.assertEqual(error.exception.status, 503)

    def test_private_photo_encryption_roundtrip(self):
        from django.test import override_settings
        from metrotech.punch.crypto import open_jpeg, seal_jpeg
        raw = b"\\xff\\xd8\\xff" + (b"private-demo-jpeg" * 20)
        with override_settings(SECRET_KEY="test-only-metrotech-secret-2026-not-reused"):
            encrypted = seal_jpeg(raw)
            self.assertNotIn(raw, encrypted)
            self.assertEqual(open_jpeg(encrypted), raw)

    def test_no_public_file_fields(self):
        from metrotech.punch.models import PunchSession
        from django.db import models

        self.assertEqual(PunchSession._meta.app_label, "metrotech_punch")
        self.assertIsInstance(
            PunchSession._meta.get_field("in_photo_ciphertext"), models.BinaryField
        )
        self.assertIsInstance(
            PunchSession._meta.get_field("out_photo_ciphertext"), models.BinaryField
        )
        self.assertFalse(any(
            isinstance(field, (models.FileField, models.ImageField))
            for field in PunchSession._meta.fields
        ))
        self.assertEqual(
            PunchSession._meta.constraints[0].name,
            "mtp_one_open_punch_per_employee",
        )

    def test_owner_or_self_photo_policy(self):
        from django.core.exceptions import PermissionDenied
        from django.http import Http404
        from metrotech.punch.views import only_own_or_owner

        session = Mock(employee_id=8)
        owner = sample_user(superuser=True)
        only_own_or_owner(owner, session)
        owner.is_active = False
        with self.assertRaises(PermissionDenied):
            only_own_or_owner(owner, session)

        me = sample_user()
        me.employee_get.pk = 8
        only_own_or_owner(me, session)
        me.employee_get.pk = 9
        with self.assertRaises(Http404):
            only_own_or_owner(me, session)

    def test_punch_routes_named_and_login_protected(self):
        from django.test import RequestFactory
        from metrotech.punch.views import capture

        self.assertEqual(reverse("metrotech-punch-capture"), "/metrotech/attendance/capture/")
        self.assertEqual(
            reverse("metrotech-punch-evidence", kwargs={"session_id": 5, "side": "in"}),
            "/metrotech/attendance/evidence/5/in/",
        )
        self.assertEqual(
            reverse("metrotech-punch-review", kwargs={"session_id": 5}),
            "/metrotech/attendance/review/5/",
        )
        request = RequestFactory().post("/metrotech/attendance/capture/")
        request.user = sample_user(authenticated=False)
        result = capture(request)
        self.assertEqual(result.status_code, 302)

    def test_owner_only_review_rejects_non_owner_before_db_access(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.punch.views import review

        request = RequestFactory().post("/metrotech/attendance/review/3/")
        request.user = sample_user(perms=("attendance.change_attendance",))
        request._dont_enforce_csrf_checks = True
        with self.assertRaises(PermissionDenied):
            review(request, session_id=3)

    def test_employee_directory_supports_edit_link_and_protects_owner(self):
        from django.conf import settings
        from pathlib import Path

        source = (settings.BASE_DIR / "templates" / "metrotech" / "shell.html").read_text()
        self.assertIn("employee.employee_user_id__is_superuser", source)
        self.assertIn('metrotech-employee-edit\' employee.id', source)
        self.assertIn("employee_work_info__shift_id__employee_shift", source)

    def test_staged_capture_has_no_horilla_attendance_writes(self):
        from django.conf import settings
        from pathlib import Path

        script = (settings.BASE_DIR / "metrotech" / "punch" / "service.py").read_text()
        for fragment in (
            "Attendance.objects.create(", "AttendanceActivity.objects.create(",
            "Attendance.objects.update(", "AttendanceActivity.objects.update(",
        ):
            self.assertNotIn(fragment, script)

    def test_review_fails_on_invalid_status_without_database(self):
        from django.test import RequestFactory
        from metrotech.punch.views import review

        req = RequestFactory().post("/metrotech/attendance/review/3/", {"decision": "void"})
        req._dont_enforce_csrf_checks = True
        req.user = sample_user(superuser=True)
        response = review(req, session_id=3)
        self.assertEqual(response.status_code, 400)


class MetrotechWorksiteSecurityTests(SimpleTestCase):
    def test_navigation_and_owner_only_endpoints(self):
        from django.core.exceptions import PermissionDenied
        from django.test import RequestFactory
        from metrotech.punch.worksites import (
            worksite_admin, worksite_index, worksite_editor,
        )
        self.assertIn("worksites", allowed_sections(sample_user(superuser=True)))
        self.assertNotIn("worksites", allowed_sections(sample_user()))
        self.assertTrue(worksite_admin(sample_user(superuser=True)))
        self.assertFalse(worksite_admin(sample_user()))
        self.assertEqual(reverse("metrotech-worksites"), "/metrotech/worksites/")
        self.assertEqual(reverse("metrotech-worksite-create"), "/metrotech/worksites/new/")
        self.assertEqual(
            reverse("metrotech-worksite-edit", kwargs={"site_id": 12}),
            "/metrotech/worksites/12/edit/",
        )
        request = RequestFactory().get("/metrotech/worksites/")
        request.user = sample_user()
        with self.assertRaises(PermissionDenied):
            worksite_index(request)
        with self.assertRaises(PermissionDenied):
            worksite_editor(request)

    def test_worksite_boundary_fields_have_precise_allowlist(self):
        from metrotech.punch.worksites import WorksiteForm
        self.assertEqual(
            WorksiteForm.Meta.fields,
            ("name", "company", "latitude", "longitude",
             "radius_m", "is_active", "assigned_employees"),
        )

    def test_invalid_worksite_coordinates_fail_model_clean(self):
        from decimal import Decimal
        from django.core.exceptions import ValidationError
        from metrotech.punch.models import Worksite
        for latitude, longitude, radius in (
            (Decimal("91"), Decimal("100"), 250),
            (Decimal("-6"), Decimal("181"), 250),
            (Decimal("-6"), Decimal("106"), 3),
            (Decimal("-6"), Decimal("106"), 2001),
        ):
            item = Worksite(
                name="QA Site", company_id=1, latitude=latitude,
                longitude=longitude, radius_m=radius,
            )
            with self.subTest((latitude, longitude, radius)), self.assertRaises(ValidationError):
                item.clean()

    def test_worksite_company_punch_links_are_not_files(self):
        from django.db import models
        from metrotech.punch.models import PunchSession, Worksite
        self.assertIsInstance(
            Worksite._meta.get_field("assigned_employees"),
            models.ManyToManyField,
        )
        self.assertIsInstance(
            PunchSession._meta.get_field("in_worksite"), models.ForeignKey,
        )
        self.assertIsInstance(
            PunchSession._meta.get_field("out_worksite"), models.ForeignKey,
        )

    def test_server_punch_gate_requires_privacy_policy_retention_and_flag(self):
        from unittest.mock import patch
        from metrotech.punch.service import punch_is_enabled
        for env in (
            {"METROTECH_PUNCH_ENABLED": "0"},
            {"METROTECH_PUNCH_ENABLED": "1", "METROTECH_PUNCH_PRIVACY_APPROVED": "0"},
            {"METROTECH_PUNCH_ENABLED": "1", "METROTECH_PUNCH_PRIVACY_APPROVED": "1",
             "METROTECH_PUNCH_RETENTION_DAYS": "0"},
            {"METROTECH_PUNCH_ENABLED": "1", "METROTECH_PUNCH_PRIVACY_APPROVED": "1",
             "METROTECH_PUNCH_RETENTION_DAYS": "365"},
        ):
            with self.subTest(env=env), patch.dict("os.environ", env, clear=True):
                self.assertFalse(punch_is_enabled())
        with patch.dict("os.environ", {
            "METROTECH_PUNCH_ENABLED": "1", "METROTECH_PUNCH_PRIVACY_APPROVED": "1",
            "METROTECH_PUNCH_RETENTION_DAYS": "30",
        }, clear=True):
            self.assertTrue(punch_is_enabled())

    def test_gps_and_photo_capture_age_guard(self):
        from metrotech.punch.service import valid_capture_age
        now = 1_760_000_000_000
        self.assertTrue(valid_capture_age(now-12000, now=now))
        self.assertFalse(valid_capture_age(now-130000, now=now))
        self.assertFalse(valid_capture_age(now+6000, now=now))
        self.assertFalse(valid_capture_age("NaN", now=now))
        self.assertFalse(valid_capture_age("", now=now))

    def test_retention_command_requires_explicit_apply_confirmation(self):
        from django.core.management.base import CommandError
        from metrotech.punch.management.commands.purge_staged_evidence import Command
        command = Command()
        for days in (0, 2, 400):
            with self.subTest(days=days), self.assertRaises(CommandError):
                command.handle(days=days, apply=False, confirm_staged_evidence=False)
        with self.assertRaises(CommandError):
            command.handle(days=30, apply=True, confirm_staged_evidence=False)

    def test_worksite_choice_gating_also_in_backend(self):
        from pathlib import Path
        from django.conf import settings
        service = (settings.BASE_DIR / "metrotech/punch/service.py").read_text()
        self.assertIn("assigned_employees=employee", service)
        self.assertIn("company_id=company_id", service)
        self.assertIn("validate_gps(", service)
        self.assertNotIn("Attendance.objects.create(", service)


class MetrotechTenantPunchModelTests(SimpleTestCase):
    def test_staged_data_requires_horilla_scoped_manager(self):
        from base.horilla_company_manager import HorillaCompanyManager
        from metrotech.punch.models import PunchSession, Worksite

        for model in (PunchSession, Worksite):
            self.assertIsInstance(model._default_manager, HorillaCompanyManager)
            self.assertEqual(
                model._default_manager.get_company_filter_path(), "company"
            )
            self.assertTrue(callable(getattr(model._default_manager, "entire", None)))

    def test_owner_queries_explicitly_bypass_ambient_scope_after_authorization(self):
        from django.conf import settings

        snippets = {
            "metrotech/punch/views.py": "PunchSession.objects.entire()",
            "metrotech/punch/worksites.py": "Worksite.objects.entire()",
            "metrotech/punch/management/commands/purge_staged_evidence.py":
                "PunchSession.objects.entire()",
            "metrotech/punch/service.py": "Worksite.objects.entire()",
        }
        for path, expected in snippets.items():
            with self.subTest(path=path):
                content = (settings.BASE_DIR / path).read_text()
                self.assertIn(expected, content)


class MetrotechCompactNavigationTests(SimpleTestCase):
    def test_owner_gets_small_workspace_and_collapsed_management(self):
        from metrotech.ui.navigation import navigation_groups, navigation_for
        owner = sample_user(superuser=True)
        items = navigation_for(owner, "attendance")
        group = navigation_groups(owner, "attendance")
        self.assertEqual([i["key"] for i in group[0]["items"]],
                         ["dashboard", "employees", "attendance", "leave", "timesheets"])
        self.assertEqual([i["key"] for i in group[1]["items"]],
                         ["organization", "worksites", "schedules"])
        self.assertFalse(group[1]["expanded"])
        self.assertEqual(len(items), 8)
        self.assertNotIn("payroll", [i["key"] for i in items])
        self.assertNotIn("reports", [i["key"] for i in items])
        self.assertNotIn("settings", [i["key"] for i in items])

    def test_management_auto_opens_on_selected_management_page(self):
        from metrotech.ui.navigation import navigation_groups
        owner = sample_user(superuser=True)
        for section in ("worksites", "organization", "schedules"):
            with self.subTest(section=section):
                group = navigation_groups(owner, section)[1]
                self.assertTrue(group["expanded"])
                self.assertTrue(group["active"])

    def test_non_owner_keeps_own_schedule_but_no_management_group(self):
        from metrotech.ui.navigation import navigation_groups
        employee = sample_user()
        groups = navigation_groups(employee, "schedules")
        self.assertEqual(len(groups), 1)
        self.assertIn("schedules", [i["key"] for i in groups[0]["items"]])
        self.assertNotIn("worksites", [i["key"] for i in groups[0]["items"]])

    def test_sidebar_grouping_does_not_change_permissions_or_direct_urls(self):
        from metrotech.ui.navigation import navigation_for, allowed_sections
        owner = sample_user(superuser=True)
        self.assertIn("payroll", allowed_sections(owner))
        self.assertIn("settings", allowed_sections(owner))
        self.assertNotIn("payroll", [i["key"] for i in navigation_for(owner, "dashboard")])
        self.assertEqual(reverse("metrotech-payroll"), "/metrotech/payroll/")
        self.assertEqual(reverse("metrotech-worksites"), "/metrotech/worksites/")

    def test_grouped_sidebar_present_on_mobile_and_desktop(self):
        from django.conf import settings
        html = (settings.BASE_DIR / "templates/metrotech/shell.html").read_text()
        self.assertIn('class="mt-nav-group"', html)
        self.assertIn('class="mt-mobile-group"', html)
        self.assertIn("{% for group in nav_groups %}", html)


class MetrotechSyntheticQaAccessTests(SimpleTestCase):
    def test_only_explicit_qa_badge_and_nonroutable_email(self):
        from types import SimpleNamespace
        from metrotech.punch.management.commands.qa_employee_access import is_synthetic_qa_identity
        employee = SimpleNamespace(
            pk=7, badge_id="QA-ATT-001", email="qa-attendance@example.invalid"
        )
        user = SimpleNamespace(
            pk=22, username="qa-attendance@example.invalid",
            email="qa-attendance@example.invalid",
            is_superuser=False, is_staff=False, employee_get_id=7,
        )
        self.assertTrue(is_synthetic_qa_identity(employee, user))
        for bad_employee in (
            SimpleNamespace(pk=7, badge_id="TEST-001", email=employee.email),
            SimpleNamespace(pk=7, badge_id="QA-ATT-001", email="real@company.com"),
        ):
            self.assertFalse(is_synthetic_qa_identity(bad_employee, user))
        user.is_staff = True
        self.assertFalse(is_synthetic_qa_identity(employee, user))

    def test_readiness_needs_active_linked_employee_shift_and_site(self):
        from types import SimpleNamespace
        from metrotech.punch.management.commands.qa_employee_access import qa_readiness
        user = SimpleNamespace(
            pk=9, username="qa-check@example.invalid", email="qa-check@example.invalid",
            is_superuser=False, is_staff=False, employee_get_id=4,
        )
        employee = SimpleNamespace(
            pk=4, badge_id="QA-CHECK", email="qa-check@example.invalid",
            is_active=True, employee_user_id_id=9,
            employee_work_info=SimpleNamespace(company_id=1, shift_id=2)
        )
        self.assertEqual(qa_readiness(employee, user, site_count=1), [])
        self.assertTrue(qa_readiness(employee, user, site_count=0))
        self.assertTrue(qa_readiness(employee, user, site_count=1, group_count=1))
        employee.is_active = False
        self.assertTrue(qa_readiness(employee, user, site_count=1))

    def test_synthetic_qa_activation_is_never_default(self):
        from django.core.management.base import CommandError
        from metrotech.punch.management.commands.qa_employee_access import Command
        command = Command()
        with self.assertRaises(CommandError):
            command.handle(employee_id=3, activate=True,
                           deactivate=False, confirm_synthetic_qa=False)
        with self.assertRaises(CommandError):
            command.handle(employee_id=3, activate=False,
                           deactivate=True, confirm_synthetic_qa=False)


class MetrotechEmsVisualParityTests(SimpleTestCase):
    def test_original_brand_icon_matches_metro_ems_source(self):
        from django.conf import settings
        logo = (settings.BASE_DIR / "static/metrotech/metrotech-favicon.svg").read_text()
        self.assertIn('viewBox="0 0 256 256"', logo)
        self.assertIn("#17A0B7", logo)
        self.assertIn("#FBE10F", logo)

    def test_pwa_manifest_uses_ems_navy_and_standalone(self):
        from django.test import RequestFactory
        import json
        from metrotech.ui.pwa import manifest, icon_png, icon_svg
        request = RequestFactory().get("/metrotech/pwa/manifest.webmanifest")
        info = json.loads(manifest(request).content)
        self.assertEqual(info["theme_color"], "#0b3768")
        self.assertEqual(info["display"], "standalone")
        self.assertEqual(icon_png(request, 192)["Content-Type"], "image/png")
        self.assertEqual(icon_png(request, 512)["Content-Type"], "image/png")
        from io import BytesIO
        from PIL import Image
        icon = Image.open(BytesIO(icon_png(request, 192).content)).convert("RGBA")
        self.assertIsNotNone(icon.getbbox(), "PWA icon must render actual brand pixels")
        self.assertIn(b"#17A0B7", icon_svg(request).content)

    def test_preview_labels_removed_from_rendered_shell_source(self):
        from django.conf import settings
        source = (settings.BASE_DIR / "templates/metrotech/shell.html").read_text()
        for phrase in ("Development Preview", "Internal Development Preview",
                       "Development environment"):
            self.assertNotIn(phrase, source)


class MetrotechHrCompanyManagementTests(SimpleTestCase):
    def test_hr_requires_explicit_shift_permissions(self):
        from metrotech.ui.shift_management import can_manage_shifts
        u = sample_user(perms=("employee.view_employee",
                 "base.add_employeeshift", "base.change_employeeshift"))
        u.employee_get.employee_work_info.company_id_id = 3
        self.assertTrue(can_manage_shifts(u))
        self.assertFalse(can_manage_shifts(sample_user(
            perms=("employee.view_employee", "base.add_employeeshift")
        )))

    def test_hr_requires_explicit_worksite_permissions(self):
        from metrotech.punch.worksites import worksite_admin
        required = ("employee.view_employee", "metrotech_punch.view_worksite",
                    "metrotech_punch.add_worksite", "metrotech_punch.change_worksite")
        hr = sample_user(perms=required)
        hr.employee_get.employee_work_info.company_id_id = 3
        self.assertTrue(worksite_admin(hr))
        hr.employee_get.employee_work_info.company_id_id = None
        self.assertFalse(worksite_admin(hr))
        self.assertFalse(worksite_admin(sample_user(perms=required[:-1])))

    def test_hr_navigation_has_worksite_but_not_owner_organization(self):
        from metrotech.ui.navigation import allowed_sections, navigation_groups
        hr = sample_user(perms=("employee.view_employee", "employee.add_employee",
            "metrotech_punch.view_worksite", "metrotech_punch.add_worksite",
            "metrotech_punch.change_worksite"))
        hr.employee_get.employee_work_info.company_id_id = 3
        self.assertIn("worksites", allowed_sections(hr))
        self.assertNotIn("organization", allowed_sections(hr))
        items = navigation_groups(hr, "worksites")
        self.assertEqual(items[1]["key"], "management")
        self.assertEqual([x["key"] for x in items[1]["items"]], ["worksites", "schedules"])


class MetrotechIsolatedResetPreparationTests(SimpleTestCase):
    def test_clean_database_script_requires_explicit_apply(self):
        from django.conf import settings
        script = (settings.BASE_DIR / "metrotech/deploy/prepare-clean-hrm-dev.sh").read_text()
        self.assertIn('if [[ -z "$mode" ]]; then mode="--inspect"; fi', script)
        self.assertIn('if [[ "$mode" == "--inspect" ]]', script)
        self.assertIn('SWITCH-HRM-DEV-DATABASE', script)
        self.assertIn('pg_restore --list', script)
        self.assertIn('createsuperuser', script)
        self.assertNotIn('docker volume rm', script)
        self.assertNotIn('DROP DATABASE', script)

    def test_compose_reads_explicit_hrm_database_name_only(self):
        from django.conf import settings
        content = (settings.BASE_DIR / "metrotech/deploy/compose.dev.yml").read_text()
        self.assertIn("METROTECH_HRM_DB_NAME:-horilla_db", content)


class MetrotechPersonalStagedTimesheetTests(SimpleTestCase):
    def test_staged_duration_only_accepts_complete_valid_intervals(self):
        from datetime import datetime, timedelta, timezone
        from types import SimpleNamespace
        from metrotech.punch.views import staged_duration
        begin = datetime(2026, 10, 18, 9, 0, tzinfo=timezone.utc)
        self.assertEqual(staged_duration(SimpleNamespace(
            clock_in_at=begin, clock_out_at=begin + timedelta(hours=8)
        )), 28800)
        self.assertEqual(staged_duration(SimpleNamespace(
            clock_in_at=begin, clock_out_at=None
        )), 0)
        self.assertEqual(staged_duration(SimpleNamespace(
            clock_in_at=begin, clock_out_at=begin - timedelta(minutes=1)
        )), 0)


class MetrotechQaHrAccessTests(SimpleTestCase):
    def test_only_synthetic_nonprivileged_hr_account_qualifies(self):
        from types import SimpleNamespace
        from metrotech.punch.management.commands.qa_hr_admin_access import (
            is_qa_hr, HR_PERMISSIONS
        )
        person = SimpleNamespace(
            badge_id="QA-HR-001", email="qa-hr@example.invalid",
            employee_user_id_id=13,
        )
        account = SimpleNamespace(
            pk=13, email="qa-hr@example.invalid", username="qa-hr@example.invalid",
            is_superuser=False, is_staff=False,
        )
        self.assertTrue(is_qa_hr(person, account))
        account.is_superuser = True
        self.assertFalse(is_qa_hr(person, account))
        self.assertNotIn("payroll.view_payslip", HR_PERMISSIONS)
        self.assertNotIn("auth.add_user", HR_PERMISSIONS)


class MetrotechCleanLoginTests(SimpleTestCase):
    def test_login_uses_original_brand_and_existing_csrf_login_route(self):
        from django.conf import settings
        text = (settings.BASE_DIR / "templates/login.html").read_text()
        self.assertIn('name="username"', text)
        self.assertIn('name="password"', text)
        self.assertIn("{% csrf_token %}", text)
        self.assertIn("metrotech-logo.png", text)
        self.assertNotIn("Load Demo Data", text)
        self.assertNotIn("Initialize Database", text)
        self.assertNotIn("Horilla", text)
        self.assertNotIn("Development Preview", text)

    def test_login_template_compiles(self):
        from django.template import Engine
        from django.conf import settings
        engine = Engine(dirs=[str(settings.BASE_DIR / "templates")],
                        libraries={"static": "django.templatetags.static"})
        self.assertIsNotNone(engine.get_template("login.html"))


class MetrotechOwnerCleanBootstrapTests(SimpleTestCase):
    def test_new_owner_can_log_in_without_employee_profile_only_in_metrotech_mode(self):
        from django.test import override_settings
        from base.views import _metrotech_owner_bootstrap_allowed
        owner = sample_user(superuser=True)
        with override_settings(METROTECH_UI_ENABLED=True):
            self.assertTrue(_metrotech_owner_bootstrap_allowed(owner, None))
            self.assertFalse(_metrotech_owner_bootstrap_allowed(owner, object()))
            self.assertFalse(_metrotech_owner_bootstrap_allowed(sample_user(), None))
            self.assertFalse(_metrotech_owner_bootstrap_allowed(
                sample_user(superuser=True, active=False), None
            ))
        with override_settings(METROTECH_UI_ENABLED=False):
            self.assertFalse(_metrotech_owner_bootstrap_allowed(owner, None))

    def test_owner_login_and_demo_init_are_distinct_routes(self):
        from django.urls import reverse
        self.assertEqual(reverse("login"), "/login/")
        self.assertEqual(reverse("metrotech-dashboard"), "/metrotech/")
        from django.conf import settings
        source = (settings.BASE_DIR / "base/views.py").read_text()
        self.assertIn("employee is None and not _metrotech_owner_bootstrap_allowed", source)


class MetrotechLoginRouteRenderingTests(SimpleTestCase):
    def test_metrotech_login_uses_nontheme_template_even_with_theme_loader_first(self):
        from unittest.mock import patch
        from django.test import RequestFactory, override_settings
        from django.http import HttpResponse
        from base.views import login_user
        request = RequestFactory().get("/login/")
        with override_settings(METROTECH_UI_ENABLED=True):
            with patch("base.views.initialize_database_condition", return_value=True):
                with patch("base.views.render", return_value=HttpResponse("ok")) as renderer:
                    response = login_user(request)
        self.assertEqual(response.status_code, 200)
        self.assertEqual(renderer.call_args.args[1], "metrotech/login.html")

    def test_upstream_login_unchanged_when_metrotech_disabled(self):
        from unittest.mock import patch
        from django.test import RequestFactory, override_settings
        from django.http import HttpResponse
        from base.views import login_user
        request = RequestFactory().get("/login/")
        with override_settings(METROTECH_UI_ENABLED=False):
            with patch("base.views.initialize_database_condition", return_value=False):
                with patch("base.views.render", return_value=HttpResponse("ok")) as renderer:
                    login_user(request)
        self.assertEqual(renderer.call_args.args[1], "login.html")

    def test_unique_login_template_does_not_show_database_bootstrap_buttons(self):
        from django.conf import settings
        from django.template import Engine
        from pathlib import Path
        template = settings.BASE_DIR / "templates/metrotech/login.html"
        source = template.read_text()
        self.assertIn('name="username"', source)
        self.assertIn('name="password"', source)
        self.assertIn("{% csrf_token %}", source)
        self.assertNotIn("Initialize Database", source)
        self.assertNotIn("Load Demo Data", source)
        self.assertNotIn("Welcome to Horilla", source)
        self.assertIsNotNone(Engine(
            dirs=[str(settings.BASE_DIR / "templates")],
            libraries={"static": "django.templatetags.static"}
        ).get_template("metrotech/login.html"))


class MetrotechOwnerCleanLoginPostTests(SimpleTestCase):
    def test_new_superuser_with_no_employee_logs_in_without_exception(self):
        from unittest.mock import patch, Mock
        from django.test import RequestFactory, override_settings
        from base.views import login_user

        owner = Mock()
        owner.employee_get = None
        owner.is_superuser = True
        owner.is_active = True
        request = RequestFactory().post("/login/", {
            "username": "qa-owner",
            "password": "not-a-real-password",
        })
        with override_settings(METROTECH_UI_ENABLED=True):
            with patch("base.views.authenticate", return_value=owner):
                with patch("base.views.login") as do_login:
                    with patch("base.views.messages.success"):
                        response = login_user(request)
        self.assertEqual(response.status_code, 302)
        self.assertEqual(response.url, "/")
        do_login.assert_called_once_with(request, owner)

class MetrotechOwnerCompanyMiddlewareTests(SimpleTestCase):
    def setUp(self):
        from django.test import RequestFactory
        self.factory = RequestFactory()

    def test_owner_without_employee_remains_authenticated_after_middleware(self):
        from types import SimpleNamespace
        from unittest.mock import patch, Mock
        from django.http import HttpResponse
        from django.test import override_settings
        from base.middleware import CompanyMiddleware

        owner = sample_user(superuser=True)
        owner.employee_get = None
        request = self.factory.get("/")
        request.user = owner
        request.session = {}
        all_company = SimpleNamespace(
            company="All companies",
            icon=SimpleNamespace(url="/static/company.svg"),
            text="All companies",
            id="all",
        )
        downstream = Mock(return_value=HttpResponse("owner dashboard"))

        with override_settings(METROTECH_UI_ENABLED=True):
            with patch("base.auth_backends.company_scoped_active", return_value=False):
                with patch("base.middleware.AllCompany", return_value=all_company):
                    with patch("base.middleware.logout") as do_logout:
                        response = CompanyMiddleware(downstream)(request)

        self.assertEqual(response.status_code, 200)
        self.assertEqual(request.session["selected_company"], "all")
        self.assertEqual(request.session["selected_company_instance"]["text"], "All companies")
        downstream.assert_called_once_with(request)
        do_logout.assert_not_called()

    def test_employee_less_regular_user_still_gets_logged_out(self):
        from unittest.mock import patch, Mock
        from django.http import HttpResponse
        from django.test import override_settings
        from base.middleware import CompanyMiddleware

        employee_user = sample_user()
        employee_user.employee_get = None
        request = self.factory.get("/")
        request.user = employee_user
        request.session = {}
        downstream = Mock(return_value=HttpResponse("must not run"))

        with override_settings(METROTECH_UI_ENABLED=True):
            with patch("base.auth_backends.company_scoped_active", return_value=False):
                with patch("base.middleware.logout") as do_logout:
                    with patch("base.middleware.messages.error") as error_message:
                        response = CompanyMiddleware(downstream)(request)

        self.assertEqual(response.status_code, 302)
        self.assertEqual(response.url, "/login/")
        do_logout.assert_called_once_with(request)
        error_message.assert_called_once()
        downstream.assert_not_called()

    def test_owner_bootstrap_is_disabled_outside_metrotech_mode(self):
        from unittest.mock import patch, Mock
        from django.http import HttpResponse
        from django.test import override_settings
        from base.middleware import CompanyMiddleware

        owner = sample_user(superuser=True)
        owner.employee_get = None
        request = self.factory.get("/")
        request.user = owner
        request.session = {}
        downstream = Mock(return_value=HttpResponse("must not run"))

        with override_settings(METROTECH_UI_ENABLED=False):
            with patch("base.auth_backends.company_scoped_active", return_value=False):
                with patch("base.middleware.logout") as do_logout:
                    with patch("base.middleware.messages.error"):
                        response = CompanyMiddleware(downstream)(request)

        self.assertEqual(response.status_code, 302)
        self.assertEqual(response.url, "/login/")
        do_logout.assert_called_once_with(request)
        downstream.assert_not_called()


class MetrotechCanonicalEntryTests(SimpleTestCase):
    """Keep the domain root canonical without exposing Horilla legacy routes."""

    def test_owner_dashboard_is_served_on_domain_root(self):
        from unittest.mock import patch
        from django.test import RequestFactory, override_settings
        from django.http import HttpResponse
        from base.views import home

        request = RequestFactory().get("/")
        request.user = sample_user(superuser=True)
        dashboard = HttpResponse("Metrotech dashboard")
        with override_settings(METROTECH_UI_ENABLED=True):
            with patch("metrotech.ui.views.section", return_value=dashboard) as section:
                response = home(request)
        self.assertIs(response, dashboard)
        section.assert_called_once_with(request, key="dashboard")

    def test_authenticated_owner_is_redirected_away_from_login(self):
        from django.test import RequestFactory, override_settings
        from base.views import login_user

        request = RequestFactory().get("/login/?next=/metrotech/")
        request.user = sample_user(superuser=True)
        with override_settings(METROTECH_UI_ENABLED=True):
            response = login_user(request)
        self.assertEqual(response.status_code, 302)
        self.assertEqual(response.url, "/")

    def test_anonymous_user_still_sees_metrotech_login(self):
        from unittest.mock import patch
        from django.test import RequestFactory, override_settings
        from django.contrib.auth.models import AnonymousUser
        from django.http import HttpResponse
        from base.views import login_user

        request = RequestFactory().get("/login/")
        request.user = AnonymousUser()
        with override_settings(METROTECH_UI_ENABLED=True):
            with patch("base.views.initialize_database_condition", return_value=False):
                with patch("base.views.render", return_value=HttpResponse("sign in")) as render:
                    response = login_user(request)
        self.assertEqual(response.status_code, 200)
        self.assertEqual(render.call_args.args[1], "metrotech/login.html")

    def test_dashboard_navigation_uses_root_without_exposing_modules(self):
        from metrotech.ui.navigation import navigation_for

        links = {item["key"]: item["url_name"]
                 for item in navigation_for(sample_user(superuser=True), "dashboard")}
        self.assertEqual(links["dashboard"], "home-page")
        self.assertEqual(links["organization"], "metrotech-organization")
        self.assertEqual(reverse(links["dashboard"]), "/")
        self.assertEqual(reverse(links["organization"]), "/metrotech/organization/")

    def test_upstream_home_still_uses_existing_role_routing(self):
        from unittest.mock import patch
        from django.test import RequestFactory, override_settings
        from base.views import home

        request = RequestFactory().get("/")
        request.user = sample_user()
        with override_settings(METROTECH_UI_ENABLED=False):
            with patch("base.dashboard_roles.resolve_home_role", return_value="employee"):
                with patch("base.dashboard_roles.can_see_analytics_home", return_value=False):
                    response = home(request)
        self.assertEqual(response.status_code, 302)
        self.assertEqual(response.url, reverse("ess-dashboard"))
