"""Pure server-side geofence decision helper for POC; not wired into endpoints."""
from __future__ import annotations

from dataclasses import dataclass
from math import asin, cos, isfinite, radians, sin, sqrt


@dataclass(frozen=True)
class GeoResult:
    status: str  # allowed | outside | retry
    distance_m: float
    accuracy_m: float


def _coordinates_ok(lat: float, lon: float) -> bool:
    return -90 <= lat <= 90 and -180 <= lon <= 180


def distance_meters(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    """Great-circle distance on a spherical Earth (metres)."""
    if not all(_coordinates_ok(lat, lon) for lat, lon in ((lat1, lon1), (lat2, lon2))):
        raise ValueError("Coordinates out of range")
    dlat = radians(lat2 - lat1)
    dlon = radians(lon2 - lon1)
    a = sin(dlat / 2) ** 2 + cos(radians(lat1)) * cos(radians(lat2)) * sin(dlon / 2) ** 2
    return 6371008.8 * 2 * asin(min(1.0, sqrt(a)))


def evaluate(
    center_lat: float, center_lon: float,
    employee_lat: float, employee_lon: float,
    radius_m: float, accuracy_m: float,
    max_accuracy_m: float = 30.0,
) -> GeoResult:
    if not all(isfinite(x) for x in (center_lat, center_lon, employee_lat, employee_lon, radius_m, accuracy_m, max_accuracy_m)):
        raise ValueError("Non-finite GPS input")
    if radius_m <= 0 or accuracy_m < 0 or max_accuracy_m <= 0:
        raise ValueError("Invalid radius or accuracy policy")
    d = distance_meters(center_lat, center_lon, employee_lat, employee_lon)
    if accuracy_m > max_accuracy_m:
        status = "retry"
    elif d + accuracy_m <= radius_m:
        status = "allowed"
    elif d - accuracy_m > radius_m:
        status = "outside"
    else:
        status = "retry"
    return GeoResult(status=status, distance_m=d, accuracy_m=accuracy_m)
