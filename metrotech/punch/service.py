"""Staged punch operations: server time, employee lock, crypto, and geofence.

These methods intentionally DO NOT create or update Horilla Attendance,
AttendanceActivity, overtime, or payroll rows.
"""
import os
from datetime import timedelta
from decimal import Decimal

from django.db import IntegrityError, transaction
from django.utils import timezone

from employee.models import Employee
from metrotech.punch.crypto import seal_jpeg
from metrotech.punch.models import PunchSession
from metrotech.ui.attendance_preflight import (
    MAX_SELFIE_BYTES, read_office_geofence, valid_selfie, validate_gps,
)


class PunchError(Exception):
    def __init__(self, message, status=400):
        super().__init__(message)
        self.status = status


def punch_is_enabled():
    return os.environ.get("METROTECH_PUNCH_ENABLED", "0") == "1"


def private_punch_status():
    return {"enabled": punch_is_enabled(), "geofence_ready": bool(read_office_geofence())}


def parse_capture(request):
    if not punch_is_enabled():
        raise PunchError("Staged clock-in/out is disabled by the administrator.", 503)
    config = read_office_geofence()
    if not config:
        raise PunchError("An office geofence must be configured first.", 503)
    upload = request.FILES.get("selfie")
    if not valid_selfie(upload):
        raise PunchError("Capture a fresh JPEG selfie (maximum 500 KB).", 400)
    latitude = request.POST.get("latitude")
    longitude = request.POST.get("longitude")
    accuracy = request.POST.get("accuracy")
    valid, message = validate_gps(latitude, longitude, accuracy, config)
    if not valid:
        raise PunchError(message, 422)
    # Validation consumed the input. Rewind before encrypting.
    upload.seek(0)
    photo = upload.read(MAX_SELFIE_BYTES + 1)
    if not photo or len(photo) > MAX_SELFIE_BYTES:
        raise PunchError("Invalid JPEG capture.", 400)
    return {
        "image": seal_jpeg(photo),
        "latitude": Decimal(str(latitude)).quantize(Decimal("0.000001")),
        "longitude": Decimal(str(longitude)).quantize(Decimal("0.000001")),
        "accuracy": float(accuracy),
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


@transaction.atomic
def record_punch(user, action, capture):
    """Lock employee before checking uniqueness; reject duplicate open sessions."""
    if action not in ("in", "out"):
        raise PunchError("Invalid punch action.", 400)
    if not punch_is_enabled() or not read_office_geofence():
        raise PunchError("Staged punch capture is not configured.", 503)

    employee, work = employee_for_punch(user)
    now = timezone.now()
    open_session = PunchSession.objects.select_for_update().filter(
        employee=employee, clock_out_at__isnull=True
    ).first()

    if action == "in":
        if open_session is not None:
            raise PunchError("Already clocked in. Use Clock Out to close the session.", 409)
        try:
            with transaction.atomic():
                result = PunchSession.objects.create(
                    employee=employee, company_id=work.company_id_id,
                    shift_id=work.shift_id_id, clock_in_at=now,
                    in_photo_ciphertext=capture["image"],
                    in_latitude=capture["latitude"],
                    in_longitude=capture["longitude"],
                    in_accuracy_m=capture["accuracy"],
                )
        except IntegrityError as exc:
            raise PunchError("An open punch already exists.", 409) from exc
        return result, "Clock In captured. Await Clock Out and owner review; not payroll attendance."

    if open_session is None:
        raise PunchError("No open Clock In was found for this employee.", 409)
    if now <= open_session.clock_in_at or now - open_session.clock_in_at > timedelta(hours=36):
        raise PunchError("This session cannot be closed automatically. Contact the owner.", 409)

    open_session.clock_out_at = now
    open_session.out_photo_ciphertext = capture["image"]
    open_session.out_latitude = capture["latitude"]
    open_session.out_longitude = capture["longitude"]
    open_session.out_accuracy_m = capture["accuracy"]
    open_session.review_status = PunchSession.STATUS_PENDING
    open_session.save(update_fields=[
        "clock_out_at", "out_photo_ciphertext", "out_latitude",
        "out_longitude", "out_accuracy_m", "review_status",
    ])
    return open_session, "Clock Out captured. Staged session awaits owner review; payroll is unchanged."
