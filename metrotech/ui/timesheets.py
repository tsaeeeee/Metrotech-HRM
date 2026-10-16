"""Privacy-scoped read-only weekly timesheets built from Horilla activities.

No payroll/overtime writes and no false approval states. Overnight sessions
use aware timestamps, not clock-in and clock-out wall clock subtraction.
"""
from datetime import date, datetime, timedelta
from django.utils import timezone
from employee.models import Employee
from attendance.models import AttendanceActivity


def parse_week(text, *, today=None):
    today = timezone.localdate() if today is None else today
    try:
        selected = date.fromisoformat(text) if text else today
    except (ValueError, TypeError):
        selected = today
    monday = selected - timedelta(days=selected.weekday())
    if abs((monday - (today - timedelta(days=today.weekday()))).days) > 182:
        monday = today - timedelta(days=today.weekday())
    return monday


def format_duration(seconds):
    seconds = max(0, int(seconds))
    hours, remainder = divmod(seconds, 3600)
    minutes = remainder // 60
    return f"{hours:02d}:{minutes:02d}"


def summarize_activities(records):
    """Returns raw seconds, distinct worked days and incomplete segments."""
    seconds = 0
    days = set()
    incomplete = 0
    for row in records:
        start = row.get("in_datetime")
        end = row.get("out_datetime")
        if not start and row.get("clock_in_date") and row.get("clock_in"):
            start = datetime.combine(row["clock_in_date"], row["clock_in"])
        if not end and row.get("clock_out_date") and row.get("clock_out"):
            end = datetime.combine(row["clock_out_date"], row["clock_out"])
        if (not start or not end or not hasattr(start, "tzinfo") or not hasattr(end, "tzinfo")):
            incomplete += 1
            continue
        if timezone.is_aware(start) != timezone.is_aware(end):
            incomplete += 1
            continue
        duration = (end - start).total_seconds()
        if duration <= 0 or duration > 36 * 3600:
            incomplete += 1
            continue
        seconds += int(duration)
        if row.get("attendance_date"):
            days.add(row["attendance_date"])
    return {
        "seconds": seconds, "hours": format_duration(seconds),
        "days": len(days), "incomplete": incomplete,
    }


def can_view_team_timesheets(user):
    """Employee directory permission alone must not reveal attendance details."""
    return bool(
        user.is_superuser
        or (
            user.has_perm("employee.view_employee")
            and user.has_perm("attendance.view_attendanceactivity")
        )
    )


def timesheet_page_context(user, employee, week_text):
    from metrotech.ui.views import scope_employee_directory
    start = parse_week(week_text)
    end = start + timedelta(days=6)
    may_view_team = can_view_team_timesheets(user)
    if may_view_team:
        employees = scope_employee_directory(
            Employee.objects.entire(), user, employee
        ).only("pk", "badge_id", "employee_first_name", "employee_last_name").order_by("pk")[:100]
    elif employee is not None:
        employees = Employee.objects.entire().filter(pk=employee.pk).only(
            "pk", "badge_id", "employee_first_name", "employee_last_name"
        )
    else:
        employees = Employee.objects.none()

    team = list(employees)
    ids = [item.pk for item in team]
    # Bound query to selected employees and one week. No salaries, IPs, GPS.
    activity_rows = list(AttendanceActivity.objects.entire().filter(
        employee_id__in=ids, attendance_date__range=(start, end)
    ).values(
        "employee_id", "attendance_date", "in_datetime", "out_datetime",
        "clock_in_date", "clock_in", "clock_out_date", "clock_out",
    ).order_by("employee_id", "attendance_date", "pk")[:5000])
    grouped = {item.pk: [] for item in team}
    for activity in activity_rows:
        if activity["employee_id"] in grouped:
            grouped[activity["employee_id"]].append(activity)
    rows = []
    for item in team:
        summary = summarize_activities(grouped[item.pk])
        rows.append({
            "id": item.pk,
            "name": f"{item.employee_first_name} {item.employee_last_name or ''}".strip(),
            "badge": item.badge_id,
            "hours": summary["hours"],
            "days": summary["days"],
            "incomplete": summary["incomplete"],
            "status": "Needs correction" if summary["incomplete"] else (
                "Ready for review" if summary["seconds"] else "No records"
            ),
        })
    return {
        "record_kind": "timesheets",
        "timesheet_rows": rows,
        "timesheet_week_start": start,
        "timesheet_week_end": end,
        "timesheet_previous": (start - timedelta(days=7)).isoformat(),
        "timesheet_next": (start + timedelta(days=7)).isoformat(),
        "timesheet_limited": len(team) >= 100 or len(activity_rows) >= 5000,
        "timesheet_team": may_view_team,
    }
