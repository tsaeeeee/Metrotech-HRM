"""Permission-driven navigation for Metrotech HRM.

IMPORTANT: Navigation visibility is not an authorization boundary. Views enforce
permissions separately. Explicit grants, not is_staff/group names, control
privileged pages; default role is employee.
"""

SECTIONS = {
    "dashboard": ("Dashboard", "Overview of your workspace and recent activity."),
    "employees": ("Employees", "Employee directory and workforce management."),
    "organization": ("Organization", "Manage companies, departments, and job positions."),
    "worksites": ("Worksites", "Owner-managed GPS sites and employee authorizations."),
    "attendance": ("Attendance", "Selfie/GPS preflight and staged punch capture (not payroll attendance)."),
    "leave": ("Leave", "Your leave request history."),
    "schedules": ("Schedules", "View and manage work shifts."),
    "timesheets": ("Timesheets", "Read-only weekly activity summaries and exception status."),
    "payroll": ("Payroll", "Payroll information and payslips."),
    "reports": ("Reports", "HR and attendance reports."),
    "settings": ("Settings", "System configuration and access control."),
}

# No payroll data exposed by this POC navigation. A salary access audit is
# required before enabling any financial read/export routes.
def allowed_sections(user):
    if not getattr(user, "is_authenticated", False) or not getattr(user, "is_active", True):
        return ()

    allowed = ["dashboard", "attendance", "leave", "schedules", "timesheets", "payroll"]

    # Superuser is a deliberately privileged Metrotech owner/admin role.
    if user.is_superuser or user.has_perm("employee.view_employee"):
        allowed.append("employees")

    if user.is_superuser or user.has_perm("attendance.view_attendance"):
        allowed.append("reports")

    if user.is_superuser:
        allowed.extend(("organization", "worksites", "settings"))
    elif (user.has_perm("employee.view_employee")
          and user.has_perm("metrotech_punch.view_worksite")
          and user.has_perm("metrotech_punch.add_worksite")
          and user.has_perm("metrotech_punch.change_worksite")):
        try:
            if user.employee_get.employee_work_info.company_id_id:
                allowed.append("worksites")
        except (AttributeError, TypeError):
            pass

    return tuple(key for key in SECTIONS if key in allowed)


def resolve_role(user):
    """Presentation label only; never used to grant backend authorization."""
    if user.is_superuser:
        return "Owner / System Admin"
    if user.has_perm("employee.view_employee"):
        return "HR Administrator"
    if user.has_perm("attendance.view_attendance") or user.has_perm("leave.view_leaverequest"):
        return "Supervisor"
    return "Employee"


# Only show implemented modules in navigation. Authorization is still
# determined solely by allowed_sections() and the endpoint access checks.
# Prototype pages are not deleted or exposed to anyone new.
NAV_HIDDEN = frozenset(("payroll", "reports", "settings"))
OWNER_MANAGEMENT = frozenset(("organization", "worksites", "schedules"))


def navigation_for(user, selected):
    allowed = allowed_sections(user)
    is_owner = bool(getattr(user, "is_superuser", False))
    is_hr = (not is_owner and getattr(user, "is_authenticated", False)
             and user.has_perm("employee.view_employee")
             and user.has_perm("employee.add_employee"))
    ordered = ("dashboard", "employees", "attendance", "leave",
               "timesheets", "organization", "worksites", "schedules")
    return [
        {
            "key": key,
            "label": SECTIONS[key][0],
            # Dashboard has a clean canonical root; other module routes stay
            # under the guarded Metrotech namespace until their URL migration.
            "url_name": "home-page" if key == "dashboard" else f"metrotech-{key}",
            "active": selected == key,
            "icon": SECTIONS[key][0][0],
            "group": "management" if ((is_owner and key in OWNER_MANAGEMENT)
                                      or (is_hr and key in ("worksites", "schedules")))
                     else "workspace",
        }
        for key in ordered
        if key in allowed and key not in NAV_HIDDEN
    ]


def navigation_groups(user, selected):
    """One expandable Owner group; still use native links for each section."""
    items = navigation_for(user, selected)
    workspace = [item for item in items if item["group"] == "workspace"]
    management = [item for item in items if item["group"] == "management"]
    return [
        {"key": "workspace", "label": "Workspace", "expanded": True,
         "active": any(item["active"] for item in workspace), "items": workspace},
        *([{"key": "management", "label": "Management",
            "expanded": any(item["active"] for item in management),
            "active": any(item["active"] for item in management),
            "items": management}] if management else []),
    ]
