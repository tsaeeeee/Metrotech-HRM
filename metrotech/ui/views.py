"""Metrotech HRM shell plus narrowly authorized Employee create/update.

Attendance, payroll, and legacy Horilla routes remain locked down.
"""
from django.contrib.auth import logout
from django.contrib.auth.decorators import login_required
from django.core.exceptions import PermissionDenied, ValidationError
from django.db import IntegrityError
from django.http import Http404, HttpResponseRedirect
from django.shortcuts import render
from django.urls import reverse
from django.views.decorators.cache import never_cache
from django.views.decorators.csrf import csrf_protect
from django.views.decorators.clickjacking import xframe_options_deny
from django.views.decorators.http import require_GET, require_POST, require_http_methods

from metrotech.ui.employee_forms import (EmployeeIdentityForm, EmployeeAssignmentForm,
                                        actor_company_id, can_manage_employee)
from metrotech.ui.employee_service import create_employee, update_employee
from metrotech.ui.employee_validation import attach_save_validation_errors
from metrotech.ui.navigation import (
    SECTIONS,
    allowed_sections,
    navigation_for,
    navigation_groups,
    resolve_role,
)


def scope_employee_directory(queryset, user, employee):
    """Apply company isolation even if the ORM's tenant context is missing.

    Non-superusers with a global employee view permission may still see ONLY
    their assigned company. No association means fail closed. The optional
    queryset argument makes this policy unit-testable without a live database.
    """
    if user.is_superuser:
        return queryset
    try:
        company_id = employee.employee_work_info.company_id_id
    except (AttributeError, TypeError):
        company_id = None
    if company_id is None:
        return queryset.none()
    return queryset.filter(employee_work_info__company_id_id=company_id)


def build_shell_context(request, key):
    """Common read-only UI metadata. No privileged data is loaded here."""
    title, description = SECTIONS[key]
    user = request.user
    employee = getattr(user, "employee_get", None)
    return {
        "section_key": key,
        "section_title": title,
        "section_description": description,
        "nav_items": navigation_for(user, key),
        "nav_groups": navigation_groups(user, key),
        "role_name": resolve_role(user),
        "display_name": user.get_full_name() or user.get_username(),
        "has_employee_profile": employee is not None,
        "records": [],
        "record_kind": None,
        "query": "",
        "limited": False,
        "can_add_employee": can_manage_employee(user, "add"),
        "can_edit_employee": can_manage_employee(user, "change"),
    }


@login_required
@require_GET
@never_cache
@xframe_options_deny
def section(request, key):
    # Access control is enforced on EVERY route, independent of sidebar state.
    if key not in SECTIONS:
        raise PermissionDenied
    if key not in allowed_sections(request.user):
        raise PermissionDenied

    user = request.user
    employee = getattr(user, "employee_get", None)
    context = build_shell_context(request, key)

    if key == "attendance":
        from metrotech.ui.attendance_preflight import preflight_status
        from metrotech.punch.service import private_punch_status
        from metrotech.punch.views import recent_own_punches
        context["preflight_status"] = preflight_status()
        from metrotech.punch.worksites import employee_worksites
        context["punch_status"] = private_punch_status()
        context["staged_worksites"] = employee_worksites(user)
        context["staged_punches"] = recent_own_punches(user)

    if key == "schedules":
        from metrotech.ui.shift_management import schedule_page_context
        context.update(schedule_page_context(user, employee))

    if key == "timesheets":
        from metrotech.ui.timesheets import timesheet_page_context
        context.update(timesheet_page_context(user, employee, request.GET.get("week", "")))
        from metrotech.punch.views import personal_staged_timesheet
        context.update(personal_staged_timesheet(user, request.GET.get("week", "")))
        if user.is_superuser:
            from metrotech.punch.views import week_punches
            context["punch_review_rows"] = week_punches(user, request.GET.get("week", ""))

    if key == "employees":
        from django.db.models import Q
        from employee.models import Employee

        queryset = scope_employee_directory(Employee.objects.all(), user, employee)

        query = request.GET.get("q", "").strip()[:80]
        if query:
            queryset = queryset.filter(
                Q(employee_first_name__icontains=query)
                | Q(employee_last_name__icontains=query)
                | Q(badge_id__icontains=query)
            )
        context["query"] = query
        context["records"] = list(
            queryset.values(
                "id", "badge_id", "employee_first_name",
                "employee_last_name", "is_active",
                "employee_user_id__is_superuser",
            ).order_by("employee_first_name", "id")[:20]
        )
        context["record_kind"] = "employees"
        context["limited"] = True

    elif key == "attendance" and employee is not None:
        from attendance.models import AttendanceActivity

        context["records"] = list(
            AttendanceActivity.objects.filter(employee_id=employee)
            .order_by("-attendance_date", "-id")
            .values("attendance_date", "clock_in", "clock_out")[:10]
        )
        context["record_kind"] = "attendance"

    elif key == "leave" and employee is not None:
        from leave.models import LeaveRequest

        context["records"] = list(
            LeaveRequest.objects.filter(employee_id=employee)
            .order_by("-start_date", "-id")
            .values("start_date", "end_date", "requested_days", "status")[:10]
        )
        context["record_kind"] = "leave"

    response = render(request, "metrotech/shell.html", context)
    response["Cache-Control"] = "private, no-store"
    return response


@login_required
@require_GET
@never_cache
@xframe_options_deny
def employee_detail(request, employee_id):
    """Whitelisted employee fields only. Never return bank/salary/PII exports."""
    if "employees" not in allowed_sections(request.user):
        raise PermissionDenied

    from employee.models import Employee

    employee = getattr(request.user, "employee_get", None)
    queryset = scope_employee_directory(Employee.objects.all(), request.user, employee)
    record = (
        queryset.filter(pk=employee_id)
        .values(
            "id",
            "badge_id",
            "employee_first_name",
            "employee_last_name",
            "is_active",
            "employee_user_id__is_superuser",
            "employee_work_info__department_id__department",
            "employee_work_info__job_position_id__job_position",
            "employee_work_info__company_id__company",
            "employee_work_info__location",
            "employee_work_info__shift_id__employee_shift",
        )
        .first()
    )
    if record is None:
        # Do not distinguish nonexistent employee from another company.
        raise Http404

    context = build_shell_context(request, "employees")
    context["record_kind"] = "employee_detail"
    context["employee_detail"] = record
    response = render(request, "metrotech/shell.html", context)
    response["Cache-Control"] = "private, no-store"
    return response



def _employee_to_edit(request, employee_id):
    """Resolve only inside caller's company scope; hide cross-company IDs."""
    from employee.models import Employee

    actor_employee = getattr(request.user, "employee_get", None)
    candidate = scope_employee_directory(
        Employee.objects.select_related("employee_user_id", "employee_work_info"),
        request.user, actor_employee,
    ).filter(pk=employee_id).first()
    if candidate is None:
        raise Http404
    if getattr(getattr(candidate, "employee_user_id", None), "is_superuser", False):
        # Owner profiles are managed separately, not via generic HR CRUD.
        raise PermissionDenied
    return candidate


def _employee_form_context(request, mode, identity, assignment, *, record=None):
    context = build_shell_context(request, "employees")
    context["record_kind"] = "employee_form"
    context["form_mode"] = mode
    context["identity_form"] = identity
    context["assignment_form"] = assignment
    context["employee_record"] = record
    context["section_title"] = "Add Employee" if mode == "create" else "Edit Employee"
    return context


def _edit_form_instance(record):
    from employee.models import EmployeeWorkInformation
    try:
        return record.employee_work_info
    except (AttributeError, EmployeeWorkInformation.DoesNotExist):
        return EmployeeWorkInformation(employee_id=record)


@login_required
@require_http_methods(["GET", "POST"])
@csrf_protect
@never_cache
@xframe_options_deny
def employee_create(request):
    if not can_manage_employee(request.user, "add"):
        raise PermissionDenied
    if not request.user.is_superuser and actor_company_id(request.user) is None:
        raise PermissionDenied

    identity = EmployeeIdentityForm(request.POST or None)
    assignment = EmployeeAssignmentForm(request.POST or None, actor=request.user)
    if request.method == "POST" and identity.is_valid() and assignment.is_valid():
        try:
            employee = create_employee(identity, assignment)
        except IntegrityError:
            # Race against another concurrent form; transaction already rolled back.
            identity.add_error(None, "An account or employee with the same unique details already exists. Please try again.")
        except ValidationError as exc:
            attach_save_validation_errors(exc, identity, assignment, operation="create")
        else:
            return HttpResponseRedirect(
                reverse("metrotech-employee-detail", kwargs={"employee_id": employee.pk})
            )
    response = render(request, "metrotech/shell.html",
                      _employee_form_context(request, "create", identity, assignment))
    response["Cache-Control"] = "private, no-store"
    return response


@login_required
@require_http_methods(["GET", "POST"])
@csrf_protect
@never_cache
@xframe_options_deny
def employee_edit(request, employee_id):
    if not can_manage_employee(request.user, "change"):
        raise PermissionDenied
    if not request.user.is_superuser and actor_company_id(request.user) is None:
        raise PermissionDenied

    record = _employee_to_edit(request, employee_id)
    identity = EmployeeIdentityForm(request.POST or None, instance=record)
    assignment = EmployeeAssignmentForm(
        request.POST or None, actor=request.user,
        instance=_edit_form_instance(record),
    )
    if request.method == "POST" and identity.is_valid() and assignment.is_valid():
        try:
            updated = update_employee(identity, assignment)
        except IntegrityError:
            identity.add_error(None, "These changes conflict with an existing record. Please try again.")
        except ValidationError as exc:
            attach_save_validation_errors(exc, identity, assignment, operation="edit")
        else:
            return HttpResponseRedirect(
                reverse("metrotech-employee-detail", kwargs={"employee_id": updated.pk})
            )
    response = render(request, "metrotech/shell.html",
                      _employee_form_context(request, "edit", identity, assignment, record=record))
    response["Cache-Control"] = "private, no-store"
    return response


@login_required
@require_POST
@csrf_protect
@never_cache
def sign_out(request):
    """Use POST+CSRF rather than Horilla's legacy GET logout route."""
    logout(request)
    return HttpResponseRedirect(reverse("login"))
