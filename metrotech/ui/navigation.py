"""Permission-driven flat navigation for Metrotech HRM.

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


def navigation_for(user, selected):
    return [
        {
            "key": key,
            "label": SECTIONS[key][0],
            "url_name": f"metrotech-{key}",
            "active": selected == key,
            "icon": SECTIONS[key][0][0],
        }
        for key in allowed_sections(user)
    ]
