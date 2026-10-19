<?php

namespace Tests\Unit;

use App\Domain\Attendance\AttendanceRules;
use Carbon\CarbonImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

class AttendanceRulesTest extends TestCase
{
    private function worksite(): array
    {
        return [
            'latitude' => -6.21462, 'longitude' => 106.84513,
            'geofence_radius_m' => 150, 'max_accuracy_m' => 100,
            'is_active' => true,
        ];
    }

    public function test_ms_requires_active_site_for_both_punches(): void
    {
        $this->assertSame(0, AttendanceRules::checkLocation(
            'ms', -6.21462, 106.84513, 20, $this->worksite()
        ));

        $this->expectException(DomainException::class);
        AttendanceRules::checkLocation('ms', -6.21462, 106.84513, 20, null);
    }

    public function test_ms_rejects_out_of_range_coordinates(): void
    {
        $this->expectExceptionMessage('outside the assigned worksite');
        AttendanceRules::checkLocation('ms', -6.22462, 106.84513, 10, $this->worksite());
    }

    public function test_ms_rejects_inaccurate_gps_even_when_distance_is_zero(): void
    {
        $this->expectExceptionMessage('accuracy is too low');
        AttendanceRules::checkLocation('ms', -6.21462, 106.84513, 500, $this->worksite());
    }

    public function test_mobile_accepts_distinct_locations_but_requires_accurate_gps(): void
    {
        $this->assertNull(AttendanceRules::checkLocation(
            'mobile', -6.2, 106.8, 20, null
        ));
        $this->assertNull(AttendanceRules::checkLocation(
            'mobile', -6.9, 107.6, 80, null
        ));

        $this->expectExceptionMessage('GPS accuracy is too low');
        AttendanceRules::checkLocation('mobile', -6.9, 107.6, 200, null);
    }

    public function test_gps_coordinates_must_be_valid(): void
    {
        $this->expectExceptionMessage('Invalid GPS coordinates');
        AttendanceRules::checkLocation('mobile', 95, 106.8, 10, null);
    }

    public function test_mobile_eight_elapsed_hours_includes_break_and_flags_early_checkout(): void
    {
        $start = CarbonImmutable::parse('2026-10-19 09:00:00', 'UTC');
        $valid = CarbonImmutable::parse('2026-10-19 17:00:00', 'UTC');
        $early = CarbonImmutable::parse('2026-10-19 16:30:00', 'UTC');

        $this->assertSame(480, AttendanceRules::elapsedMinutes($start, $valid));
        $this->assertSame(450, AttendanceRules::elapsedMinutes($start, $early));
        $this->assertSame('valid', AttendanceRules::durationStatus('mobile', 480, 480));
        $this->assertSame('insufficient_hours', AttendanceRules::durationStatus('mobile', 450, 480));
        $this->assertSame('insufficient_hours', AttendanceRules::durationStatus('mobile', 450, 450));
    }

    public function test_over_midnight_elapsed_hours_work(): void
    {
        $in = CarbonImmutable::parse('2026-10-19 15:00:00', 'UTC');
        $out = CarbonImmutable::parse('2026-10-19 23:00:00', 'UTC');
        $this->assertSame(480, AttendanceRules::elapsedMinutes($in, $out));
        $this->assertSame('valid', AttendanceRules::durationStatus('mobile', 480, 480));
    }

    public function test_ms_uses_shift_minutes_instead_of_mobile_eight_hour_rule(): void
    {
        $this->assertSame('valid', AttendanceRules::durationStatus('ms', 360, 360));
        $this->assertSame('insufficient_hours', AttendanceRules::durationStatus('ms', 330, 360));
    }
}
