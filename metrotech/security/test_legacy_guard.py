"""POC route lockdown regression tests. No database required."""
from unittest.mock import Mock

from django.test import RequestFactory, SimpleTestCase, override_settings

from metrotech.security.legacy_guard import (
    MetrotechLegacyLockdown,
    is_permitted_path,
)


class LegacyGuardPathTests(SimpleTestCase):
    def test_allow_only_minimal_poc_endpoints(self):
        for path, verb in (
            ("/", "GET"),
            ("/login/", "POST"),
            ("/login/", "GET"),
            ("/health/", "GET"),
            ("/ready/", "HEAD"),
            ("/static/build/css/style.min.css", "GET"),
            ("/metrotech/", "GET"),
            ("/metrotech/attendance/", "GET"),
            ("/metrotech/logout/", "POST"),
        ):
            with self.subTest(path=path, verb=verb):
                self.assertTrue(is_permitted_path(path, verb))

    def test_legacy_attendance_payroll_and_api_are_blocked(self):
        for path, verb in (
            ("/attendance/clock-in", "POST"),
            ("/attendance/clock-in/", "POST"),
            ("/api/attendance/checking-in", "POST"),
            ("/horilla-api/attendance/", "POST"),
            ("/payroll/", "GET"),
            ("/payslip/", "GET"),
            ("/employee/employee-view-new/", "GET"),
            ("/dashboard/", "GET"),
            ("/admin/", "GET"),
            ("/initialize-database/", "GET"),
            ("/load-demo-database/", "POST"),
            ("/media/selfies/example.jpg", "GET"),
            ("/metrics/", "GET"),
            ("/accounts/password_reset/", "GET"),
            ("/static/../../payroll/", "POST"),
            ("/static/../../payroll/", "GET"),
            ("/static/%2e%2e/payroll/", "GET"),
            ("/metrotech/%2e%2e/payroll/", "GET"),
            ("/metrotech/../payroll/", "GET"),
            ("/static//nested/file.css", "GET"),
            ("/static/anything", "DELETE"),
            ("/", "POST"),
            ("/login/", "DELETE"),
        ):
            with self.subTest(path=path, verb=verb):
                self.assertFalse(is_permitted_path(path, verb))


class LegacyGuardMiddlewareTests(SimpleTestCase):
    def setUp(self):
        self.factory = RequestFactory()
        self.get_response = Mock(return_value=Mock(status_code=200))
        self.middleware = MetrotechLegacyLockdown(self.get_response)

    @override_settings(METROTECH_UI_ENABLED=True, METROTECH_LEGACY_LOCKDOWN=True)
    def test_denies_legacy_api_even_for_authenticated_superuser(self):
        request = self.factory.post("/horilla-api/payroll/send/")
        request.user = Mock(is_authenticated=True, is_superuser=True)
        response = self.middleware(request)
        self.assertEqual(response.status_code, 403)
        self.assertEqual(response["Cache-Control"], "no-store")
        self.get_response.assert_not_called()

    @override_settings(METROTECH_UI_ENABLED=True, METROTECH_LEGACY_LOCKDOWN=True)
    def test_does_not_interfere_with_login_or_new_shell(self):
        for method, path in (("post", "/login/"), ("get", "/metrotech/"), ("get", "/health/")):
            with self.subTest(path=path):
                response = self.middleware(getattr(self.factory, method)(path))
                self.assertEqual(response.status_code, 200)
        self.assertEqual(self.get_response.call_count, 3)

    @override_settings(METROTECH_UI_ENABLED=False, METROTECH_LEGACY_LOCKDOWN=True)
    def test_misconfigured_lockdown_is_fail_closed(self):
        response = self.middleware(self.factory.get("/metrotech/"))
        self.assertEqual(response.status_code, 403)
        self.get_response.assert_not_called()

    @override_settings(METROTECH_UI_ENABLED=False, METROTECH_LEGACY_LOCKDOWN=False)
    def test_non_metrotech_environment_remains_unchanged(self):
        response = self.middleware(self.factory.post("/payroll/send/"))
        self.assertEqual(response.status_code, 200)
        self.get_response.assert_called_once()


class MetrotechLoginRedirectTests(SimpleTestCase):
    def test_login_required_redirect_points_to_allowed_slash_route(self):
        from urllib.parse import urlsplit
        from django.conf import settings
        from django.contrib.auth.models import AnonymousUser
        from django.urls import reverse
        from metrotech.ui.organization import organization_index

        request = RequestFactory().get("/metrotech/organization/")
        request.user = AnonymousUser()
        response = organization_index(request)

        self.assertEqual(response.status_code, 302)
        target = urlsplit(response["Location"])
        self.assertEqual(settings.LOGIN_URL, reverse("login"))
        self.assertEqual(target.path, "/login/")
        self.assertEqual(target.query, "next=/metrotech/organization/")
        self.assertTrue(is_permitted_path(target.path, "GET"))
        self.assertFalse(is_permitted_path("/login", "GET"))
