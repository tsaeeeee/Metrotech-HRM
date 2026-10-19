<?php

namespace App\Domain\Scheduling;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class ShiftClock
{
    public static function minutes(string $start, string $end): int
    {
        foreach ([$start, $end] as $time) {
            if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time)) {
                throw new InvalidArgumentException('Time must be HH:MM in 24-hour format.');
            }
        }

        [$startHour, $startMinute] = array_map('intval', explode(':', $start));
        [$endHour, $endMinute] = array_map('intval', explode(':', $end));
        $startMinutes = ($startHour * 60) + $startMinute;
        $endMinutes = ($endHour * 60) + $endMinute;

        $duration = ($endMinutes - $startMinutes + 1440) % 1440;

        if ($duration < 60) {
            throw new InvalidArgumentException('Shift must last at least one hour and less than 24 hours.');
        }

        return $duration;
    }

    /**
     * Returns UTC instants, preserving the assigned logical work date.
     * The UI and storage use only Indonesian timezones for the initial POC.
     */
    public static function window(string $date, string $start, string $end, string $timezone): array
    {
        self::minutes($start, $end);

        if (!in_array($timezone, ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'], true)) {
            throw new InvalidArgumentException('Unsupported worksite timezone.');
        }

        $startLocal = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$start, $timezone);
        $endLocal = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$end, $timezone);

        if ($endLocal->lessThanOrEqualTo($startLocal)) {
            $endLocal = $endLocal->addDay();
        }

        return [
            $startLocal->utc()->format('Y-m-d H:i:s'),
            $endLocal->utc()->format('Y-m-d H:i:s'),
        ];
    }
}
