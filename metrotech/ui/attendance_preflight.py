"""Safe server-side selfie/GPS preflight, no attendance persistence.

Never accept GPS or image metadata as payroll-grade proof: coordinates can be
spoofed. This endpoint validates minimum requirements and geofence readiness,
but does NOT create Attendance or AttendanceActivity records.
"""
import math
import os
from io import BytesIO

from django.contrib.auth.decorators import login_required
from django.http import JsonResponse
from django.views.decorators.cache import never_cache
from django.views.decorators.csrf import csrf_protect
from django.views.decorators.http import require_POST
from PIL import Image, UnidentifiedImageError

MAX_SELFIE_BYTES = 512_000
MAX_ACCURACY_METERS = 100.0


def read_office_geofence(environment=None):
    """No configured latitude/longitude => fail closed. No invented HQ pins."""
    environment = os.environ if environment is None else environment
    lat = environment.get("METROTECH_ATTENDANCE_OFFICE_LAT", "")
    lon = environment.get("METROTECH_ATTENDANCE_OFFICE_LON", "")
    try:
        if not str(lat).strip() or not str(lon).strip():
            return None
        latitude = float(lat)
        longitude = float(lon)
        radius = float(environment.get("METROTECH_ATTENDANCE_OFFICE_RADIUS_M", "250"))
    except (ValueError, TypeError, OverflowError):
        return None
    if not all(map(math.isfinite, (latitude, longitude, radius))):
        return None
    if not (-90 <= latitude <= 90 and -180 <= longitude <= 180 and 25 <= radius <= 2000):
        return None
    return latitude, longitude, radius


def preflight_status():
    config = read_office_geofence()
    enabled = os.environ.get("METROTECH_ATTENDANCE_PREFLIGHT_ENABLED", "0") == "1"
    return {"ready": bool(config and enabled), "radius_m": config[2] if config else None}


def validate_gps(latitude, longitude, accuracy, config):
    """Return (ok, reason) using server-configured geofence and haversine."""
    if config is None:
        return False, "Office geofence is not configured."
    try:
        lat, lon, acc = float(latitude), float(longitude), float(accuracy)
    except (TypeError, ValueError, OverflowError):
        return False, "A fresh GPS location is required."
    if not all(map(math.isfinite, (lat, lon, acc))):
        return False, "Invalid GPS coordinates."
    if not (-90 <= lat <= 90 and -180 <= lon <= 180 and 0 < acc <= MAX_ACCURACY_METERS):
        return False, "GPS coordinates or accuracy are outside the allowed range."
    office_lat, office_lon, radius = config
    a = math.sin(math.radians(lat - office_lat) / 2) ** 2
    a += math.cos(math.radians(lat)) * math.cos(math.radians(office_lat)) * (
        math.sin(math.radians(lon - office_lon) / 2) ** 2
    )
    distance = 2 * 6371000 * math.asin(min(1.0, math.sqrt(a)))
    if distance + acc > radius:
        return False, "Your reported location and accuracy are outside the office geofence."
    return True, "Location is within the configured office geofence."


def valid_selfie(upload):
    if upload is None or not upload.size or upload.size > MAX_SELFIE_BYTES:
        return False
    if upload.content_type != "image/jpeg":
        return False
    content = upload.read(MAX_SELFIE_BYTES + 1)
    if len(content) > MAX_SELFIE_BYTES or not content.startswith(bytes.fromhex("ffd8ff")):
        return False
    try:
        with Image.open(BytesIO(content)) as img:
            if img.format != "JPEG" or img.width < 200 or img.height < 200:
                return False
            if img.width * img.height > 4_000_000:
                return False
            img.verify()
    except (UnidentifiedImageError, ValueError, OSError, Image.DecompressionBombError):
        return False
    return True


@login_required
@require_POST
@csrf_protect
@never_cache
def attendance_preflight(request):
    user = request.user
    if not user.is_active or not getattr(user, "employee_get", None):
        return JsonResponse({"ok": False, "message": "An active employee profile is required."}, status=403)
    if not user.employee_get.is_active:
        return JsonResponse({"ok": False, "message": "Employee profile is inactive."}, status=403)
    if os.environ.get("METROTECH_ATTENDANCE_PREFLIGHT_ENABLED") != "1":
        return JsonResponse({"ok": False, "message": "Attendance preflight is disabled."}, status=503)

    if not valid_selfie(request.FILES.get("selfie")):
        return JsonResponse({"ok": False, "message": "Capture a fresh JPEG selfie (max 500 KB)."}, status=400)
    worksite_id = request.POST.get("worksite_id")
    if worksite_id:
        # Only explicit employee-authorized sites; never honor arbitrary GPS pins.
        from metrotech.punch.worksites import employee_worksites
        site = next((site for site in employee_worksites(user) if str(site.pk) == str(worksite_id)), None)
        if site is None:
            return JsonResponse({"ok": False, "message": "Worksite is not authorized."}, status=403)
        config = (float(site.latitude), float(site.longitude), float(site.radius_m))
    else:
        config = read_office_geofence()
    ok, message = validate_gps(
        request.POST.get("latitude"),
        request.POST.get("longitude"),
        request.POST.get("accuracy"),
        config,
    )
    if not ok:
        return JsonResponse({"ok": False, "message": message}, status=422)
    return JsonResponse({
        "ok": True,
        "message": "Device and office preflight passed. This was NOT a clock-in/out. No attendance or photo was saved.",
        "recorded": False,
    })
