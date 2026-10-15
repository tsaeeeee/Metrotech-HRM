"""Metrotech HRM read-only shell.

This is a separate presentation layer over Horilla models. No attendance
writes, payroll exports or other mutations are added in Phase 1.
Legacy Horilla endpoints remain and require a separate security audit.
"""
from django.contrib.auth import logout
from django.contrib.auth.decorators import login_required
from django.core.exceptions import PermissionDenied
from django.http import Http404, HttpResponseRedirect
from django.shortcuts import render
from django.urls import reverse
from django.views.decorators.cache import never_cache
from django.views.decorators.csrf import csrf_protect
from django.views.decorators.clickjacking import xframe_options_deny
from django.views.decorators.http import require_GET, require_POST

from metrotech.ui.navigation import (
    SECTIONS,
    allowed_sections,
    navigation_for,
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
        "role_name": resolve_role(user),
        "display_name": user.get_full_name() or user.get_username(),
        "has_employee_profile": employee is not None,
        "records": [],
        "record_kind": None,
        "query": "",
        "limited": False,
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
            queryset.only(
                "id", "badge_id", "employee_first_name",
                "employee_last_name", "is_active"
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
            "employee_work_info__department_id__department",
            "employee_work_info__job_position_id__job_position",
            "employee_work_info__company_id__company",
            "employee_work_info__location",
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


@login_required
@require_POST
@csrf_protect
@never_cache
def sign_out(request):
    """Use POST+CSRF rather than Horilla's legacy GET logout route."""
    logout(request)
    return HttpResponseRedirect(reverse("login"))
