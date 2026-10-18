"""Private staged attendance endpoints with strict owner/employee access."""
from datetime import datetime, timedelta

from django.contrib.auth.decorators import login_required
from django.core.exceptions import PermissionDenied
from django.db import transaction
from django.http import Http404, HttpResponse, JsonResponse
from django.utils import timezone
from django.views.decorators.cache import never_cache
from django.views.decorators.clickjacking import xframe_options_deny
from django.views.decorators.csrf import csrf_protect
from django.views.decorators.http import require_GET, require_POST
from cryptography.fernet import InvalidToken

from metrotech.punch.crypto import open_jpeg
from metrotech.punch.models import PunchSession
from metrotech.punch.service import (
    PunchError, parse_capture, punch_is_enabled, private_punch_status, record_punch,
)
from metrotech.ui.timesheets import parse_week


def only_own_or_owner(user, session):
    if not user.is_active:
        raise PermissionDenied
    if user.is_superuser:
        return
    employee = getattr(user, "employee_get", None)
    if employee is None or employee.pk != session.employee_id:
        # Don't leak whether another employee's session exists.
        raise Http404


def recent_own_punches(user):
    employee = getattr(user, "employee_get", None)
    if employee is None:
        return []
    return list(PunchSession.objects.entire().filter(employee_id=employee.pk)
                .defer("in_photo_ciphertext", "out_photo_ciphertext")
                .order_by("-clock_in_at")[:10])


def week_punches(user, week_text):
    if not user.is_superuser:
        return []
    start = parse_week(week_text)
    tz = timezone.get_current_timezone()
    since = timezone.make_aware(datetime.combine(start, datetime.min.time()), tz)
    until = since + timedelta(days=7)
    return list(PunchSession.objects.entire().filter(
        clock_in_at__gte=since, clock_in_at__lt=until
    ).select_related("employee", "company", "shift")
     .defer("in_photo_ciphertext", "out_photo_ciphertext")
     .order_by("-clock_in_at")[:100])


def staged_duration(session):
    """Completed staged durations only; never Horilla/payroll hours."""
    if session.clock_out_at is None:
        return 0
    seconds = int((session.clock_out_at - session.clock_in_at).total_seconds())
    return seconds if 0 < seconds <= 36 * 3600 else 0


def personal_staged_timesheet(user, week_text):
    """Read-only, employee-only display of reviewable staged time records."""
    employee = getattr(user, "employee_get", None)
    if employee is None or not user.is_active:
        return {"my_staged_sessions": [], "my_staged_approved": "00:00"}
    start = parse_week(week_text)
    tz = timezone.get_current_timezone()
    since = timezone.make_aware(datetime.combine(start, datetime.min.time()), tz)
    until = since + timedelta(days=7)
    rows = list(PunchSession.objects.entire().filter(
        employee_id=employee.pk,
        clock_in_at__gte=since, clock_in_at__lt=until,
    ).select_related("in_worksite").defer(
        "in_photo_ciphertext", "out_photo_ciphertext"
    ).order_by("-clock_in_at")[:100])
    accepted_seconds = sum(staged_duration(row) for row in rows
                           if row.review_status == PunchSession.STATUS_APPROVED)
    return {
        "my_staged_sessions": rows,
        "my_staged_approved": f"{accepted_seconds // 3600:02d}:{(accepted_seconds % 3600) // 60:02d}",
    }


@login_required
@require_POST
@csrf_protect
@never_cache
@xframe_options_deny
def capture(request):
    if not request.user.is_active:
        raise PermissionDenied
    try:
        payload = parse_capture(request)
        session, message = record_punch(
            request.user, request.POST.get("action"), payload
        )
    except PunchError as exc:
        return JsonResponse({"ok": False, "message": str(exc)}, status=exc.status)
    response = JsonResponse({
        "ok": True, "id": session.pk, "review_status": session.review_status,
        "message": message, "horilla_attendance_written": False,
    }, status=201)
    response["Cache-Control"] = "no-store"
    return response


@login_required
@require_GET
@never_cache
@xframe_options_deny
def private_photo(request, session_id, side):
    if side not in ("in", "out"):
        raise Http404
    session = PunchSession.objects.entire().select_related("employee").filter(pk=session_id).first()
    if session is None:
        raise Http404
    only_own_or_owner(request.user, session)
    ciphertext = session.in_photo_ciphertext if side == "in" else session.out_photo_ciphertext
    if not ciphertext:
        raise Http404
    try:
        image = open_jpeg(ciphertext)
    except (InvalidToken, ValueError):
        raise Http404
    res = HttpResponse(image, content_type="image/jpeg")
    res["Cache-Control"] = "private, no-store, max-age=0"
    res["Pragma"] = "no-cache"
    res["X-Content-Type-Options"] = "nosniff"
    res["Content-Security-Policy"] = "default-src 'none'; sandbox"
    res["Referrer-Policy"] = "no-referrer"
    res["Content-Disposition"] = 'inline; filename="private-punch.jpg"'
    return res


@login_required
@require_POST
@csrf_protect
@never_cache
@xframe_options_deny
def review(request, session_id):
    user = request.user
    if not user.is_active or not user.is_superuser:
        raise PermissionDenied
    choice = request.POST.get("decision")
    if choice not in ("approved", "rejected"):
        return JsonResponse({"ok": False, "message": "Invalid review decision."}, status=400)
    with transaction.atomic():
        session = PunchSession.objects.entire().select_for_update().filter(pk=session_id).first()
        if session is None:
            raise Http404
        if session.clock_out_at is None or session.review_status != PunchSession.STATUS_PENDING:
            return JsonResponse({
                "ok": False, "message": "Only completed, pending sessions can be reviewed once.",
            }, status=409)
        session.review_status = choice
        session.reviewed_by = user
        session.reviewed_at = timezone.now()
        session.review_note = request.POST.get("note", "").strip()[:200]
        session.save(update_fields=[
            "review_status", "reviewed_by", "reviewed_at", "review_note",
        ])
    from django.shortcuts import redirect
    destination = request.META.get("HTTP_REFERER", "")
    # Avoid unsafe redirects; always use the internal timesheets list.
    return redirect("metrotech-timesheets")
