<?php

namespace App\Domain\Attendance;

use Carbon\CarbonImmutable;
use DomainException;

final class AttendanceRules
{
    /**
     * Haversine spherical distance in meters, not an anti-spoofing guarantee.
     */
    public static function distanceMeters(
        float $lat1, float $lon1, float $lat2, float $lon2
    ): float {
        foreach ([[$lat1, -90, 90], [$lat2, -90, 90], [$lon1, -180, 180], [$lon2, -180, 180]] as [$value, $low, $high]) {
            if (!is_finite($value) || $value < $low || $value > $high) {
                throw new DomainException('Invalid GPS coordinates.');
            }
        }

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);
        $a = sin($latDelta / 2) ** 2 +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lonDelta / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt(max(0, $a)), sqrt(max(0, 1 - $a)));
    }

    /**
     * Both MS and Mobile require GPS readings. MS additionally requires the
     * assigned worksite, accurate readings, and geofence compliance.
     *
     * @return int|null distance from restricted site, null for Mobile
     */
    public static function checkLocation(
        string $policy, float $latitude, float $longitude, float $accuracyMeters,
        ?array $worksite, float $mobileMaxAccuracyMeters = 100.0, ?int $radiusCap = null
    ): ?int {
        self::distanceMeters($latitude, $longitude, $latitude, $longitude);

        if (!is_finite($accuracyMeters) || $accuracyMeters < 0) {
            throw new DomainException('Invalid GPS accuracy.');
        }

        if ($policy === 'mobile') {
            if ($accuracyMeters > $mobileMaxAccuracyMeters) {
                throw new DomainException('GPS accuracy is too low.');
            }
            return null;
        }

        if ($policy !== 'ms' || !$worksite || !($worksite['is_active'] ?? false)) {
            throw new DomainException('An active assigned worksite is required.');
        }

        $maximumAccuracy = (float) $worksite['max_accuracy_m'];
        $radius = (float) $worksite['geofence_radius_m'];
        if ($accuracyMeters > $maximumAccuracy) {
            throw new DomainException('GPS accuracy is too low for this worksite.');
        }

        $distance = self::distanceMeters(
            $latitude, $longitude,
            (float) $worksite['latitude'], (float) $worksite['longitude']
        );

        // We do not silently expand the radius when location accuracy is poor.
        if ($distance > ($radiusCap === null ? $radius : min($radiusCap, $radius))) {
            throw new DomainException('Location is outside the assigned worksite.');
        }

        return (int) round($distance);
    }

    public static function elapsedMinutes(CarbonImmutable $inUtc, CarbonImmutable $outUtc): int
    {
        $seconds = $outUtc->getTimestamp() - $inUtc->getTimestamp();
        if ($seconds < 0) {
            throw new DomainException('Clock Out cannot precede Clock In.');
        }

        return intdiv($seconds, 60);
    }

    public static function durationStatus(
        string $policy, int $elapsedMinutes, int $plannedShiftMinutes
    ): string {
        if ($elapsedMinutes < 0 || $plannedShiftMinutes < 1) {
            throw new DomainException('Invalid attendance duration.');
        }
        if (!in_array($policy, ['ms', 'mobile'], true)) {
            throw new DomainException('Unknown attendance policy.');
        }

        // Eight elapsed hours, breaks included. Early checkout is *saved* and flagged.
        $requiredMinutes = $policy === 'mobile' ? 480 : $plannedShiftMinutes;

        return $elapsedMinutes >= $requiredMinutes ? 'valid' : 'insufficient_hours';
    }
}
