"""Staged worksite-authorized punch capture. Horilla attendance stays untouched."""
import math
import os
from datetime import timedelta
from decimal import Decimal, InvalidOperation

from django.db import IntegrityError, transaction
from django.utils import timezone

from employee.models import Employee
from metrotech.punch.crypto import seal_jpeg
from metrotech.punch.models import PunchSession, Worksite
from metrotech.ui.attendance_preflight import (
    MAX_SELFIE_BYTES, valid_selfie, validate_gps,
)


class PunchError(Exception):
    def __init__(self, message, status=400):
        super().__init__(message)
        self.status = status


def punch_is_enabled():
    """Require explicit privacy/retention approval before recording biometric photos."""
    if os.environ.get("METROTECH_PUNCH_ENABLED", "0") != "1":
        return False
    if os.environ.get("METROTECH_PUNCH_PRIVACY_APPROVED", "0") != "1":
        return False
    try:
        days = int(os.environ.get("METROTECH_PUNCH_RETENTION_DAYS", ""))
    except (ValueError, TypeError):
        return False
    return 7 <= days <= 90


def private_punch_status():
    return {"enabled": punch_is_enabled()}


def valid_capture_age(timestamp_ms, *, now=None):
    """Best-effort accidental replay control, NOT device attestation."""
    try:
        ts = float(timestamp_ms)
    except (TypeError, ValueError, OverflowError):
        return False
    if not math.isfinite(ts):
        return False
    now = timezone.now().timestamp() * 1000 if now is None else now
    return -5000 <= now - ts <= 120000


def parse_capture(request):
    if not punch_is_enabled():
        raise PunchError("Staged clock-in/out is disabled by the administrator.", 503)
    try:
        site_id = int(request.POST.get("worksite_id"))
    except (ValueError, TypeError, OverflowError):
        raise PunchError("Choose an authorized worksite.", 400)
    if site_id < 1:
        raise PunchError("Choose an authorized worksite.", 400)
    if not all((
        valid_capture_age(request.POST.get("gps_timestamp_ms")),
        valid_capture_age(request.POST.get("photo_timestamp_ms")),
    )):
        raise PunchError("Selfie and GPS must be freshly captured. Please retry.", 422)
    upload = request.FILES.get("selfie")
    if not valid_selfie(upload):
        raise PunchError("Capture a fresh JPEG selfie (maximum 500 KB).", 400)

    latitude = request.POST.get("latitude")
    longitude = request.POST.get("longitude")
    accuracy = request.POST.get("accuracy")
    try:
        lat, lon, acc = float(latitude), float(longitude), float(accuracy)
    except (ValueError, TypeError, OverflowError):
        raise PunchError("Valid GPS location is required.", 422)
    if (not all(math.isfinite(x) for x in (lat, lon, acc))
            or not -90 <= lat <= 90 or not -180 <= lon <= 180
            or not 0 < acc <= 100):
        raise PunchError("GPS coordinates or accuracy are invalid.", 422)

    upload.seek(0)
    photo = upload.read(MAX_SELFIE_BYTES + 1)
    if not photo or len(photo) > MAX_SELFIE_BYTES:
        raise PunchError("Invalid JPEG capture.", 400)
    try:
        lat_decimal = Decimal(str(latitude)).quantize(Decimal("0.000001"))
        lon_decimal = Decimal(str(longitude)).quantize(Decimal("0.000001"))
    except InvalidOperation:
        raise PunchError("Invalid coordinate precision.", 422)
    return {
        "image": seal_jpeg(photo),
        "latitude": lat_decimal, "longitude": lon_decimal,
        "accuracy": acc, "worksite_id": site_id,
    }


def employee_for_punch(user):
    if not user.is_authenticated or not user.is_active:
        raise PunchError("Sign in with an active employee account.", 403)
    employee = getattr(user, "employee_get", None)
    if employee is None:
        raise PunchError("A linked employee profile is required.", 403)
    employee = Employee.objects.entire().select_for_update().filter(pk=employee.pk).first()
    if employee is None or not employee.is_active or employee.employee_user_id_id != user.pk:
        raise PunchError("This employee is not eligible for staged punch capture.", 403)
    work = employee.employee_work_info
    if not work.company_id_id or not work.shift_id_id:
        raise PunchError("Ask HR to assign a company and work shift first.", 422)
    if not work.shift_id.company_id.filter(pk=work.company_id_id).exists():
        raise PunchError("The assigned shift does not belong to the employee company.", 422)
    return employee, work


def authorized_worksite(employee, company_id, requested_site):
    site = Worksite.objects.entire().filter(
        pk=requested_site, is_active=True, company_id=company_id,
        assigned_employees=employee,
    ).first()
    if site is None:
        raise PunchError("Worksite is unavailable or you are not assigned to it.", 403)
    return site


@transaction.atomic
def record_punch(user, action, capture):
    """Lock the employee before enforcing company, site, and open-session rules."""
    if action not in ("in", "out"):
        raise PunchError("Invalid punch action.", 400)
    if not punch_is_enabled():
        raise PunchError("Staged punch capture is disabled.", 503)

    employee, work = employee_for_punch(user)
    site = authorized_worksite(employee, work.company_id_id, capture.get("worksite_id"))
    good, reason = validate_gps(
        capture["latitude"], capture["longitude"], capture["accuracy"],
        (float(site.latitude), float(site.longitude), float(site.radius_m)),
    )
    if not good:
        raise PunchError(reason, 422)

    now = timezone.now()
    active = PunchSession.objects.entire().select_for_update().filter(
        employee=employee, clock_out_at__isnull=True,
    ).first()
    if action == "in":
        if active:
            raise PunchError("Already clocked in. Clock Out before starting a new session.", 409)
        try:
            with transaction.atomic():
                result = PunchSession.objects.create(
                    employee=employee, company_id=work.company_id_id,
                    shift_id=work.shift_id_id, in_worksite=site,
                    clock_in_at=now, in_photo_ciphertext=capture["image"],
                    in_latitude=capture["latitude"], in_longitude=capture["longitude"],
                    in_accuracy_m=capture["accuracy"],
                )
        except IntegrityError as exc:
            raise PunchError("An open punch already exists.", 409) from exc
        return result, "Clock In staged. Not Horilla attendance or payroll."

    if active is None:
        raise PunchError("No open Clock In exists for this employee.", 409)
    if now <= active.clock_in_at or now - active.clock_in_at > timedelta(hours=36):
        raise PunchError("Session age is invalid; contact Owner for investigation.", 409)
    active.clock_out_at = now
    active.out_worksite = site
    active.out_photo_ciphertext = capture["image"]
    active.out_latitude = capture["latitude"]
    active.out_longitude = capture["longitude"]
    active.out_accuracy_m = capture["accuracy"]
    active.review_status = PunchSession.STATUS_PENDING
    active.save(update_fields=[
        "clock_out_at", "out_worksite", "out_photo_ciphertext",
        "out_latitude", "out_longitude", "out_accuracy_m", "review_status",
    ])
    return active, "Clock Out staged; pending owner review, payroll unchanged."
