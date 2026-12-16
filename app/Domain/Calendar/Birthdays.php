<?php

namespace App\Domain\Calendar;

use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;

final class Birthdays
{
    // Only a keyed month/day lookup is persisted. Calendar reads never decrypt the employee directory.
    public static function token(#[\SensitiveParameter] ?string $nik): ?string
    {
        if (!preg_match('/^[0-9]{16}$/D', $nik ?? '')) {
            return null;
        }

        $day = (int) substr($nik, 6, 2);
        if ($day >= 41 && $day <= 71) {
            $day -= 40;
        }
        $month = (int) substr($nik, 8, 2);
        // Both centuries have identical leap rules for non-zero two-digit years.
        // Keep 29 February for 00 without trying to infer someone's age.
        if (!checkdate($month, $day, 2000 + (int) substr($nik, 10, 2))) {
            return null;
        }

        return self::lookup(sprintf('%02d-%02d', $month, $day), app('encrypter')->getKey());
    }

    private static function lookup(string $monthDay, #[\SensitiveParameter] string $key): string
    {
        return hash_hmac('sha256', 'hrm:birthday:'.$monthDay, $key);
    }

    public function month(User $viewer, CarbonImmutable $month, CarbonImmutable $today): array
    {
        // Include today even when the dashboard has navigated to another month.
        $days = [$today->format('m-d') => $today->toDateString()];
        for ($day = $month->startOfMonth(); $day->isSameMonth($month); $day = $day->addDay()) {
            $days[$day->format('m-d')] = $day->toDateString();
        }
        $dates = [];
        foreach (app('encrypter')->getAllKeys() as $key) {
            foreach ($days as $md => $date) {
                $dates[self::lookup($md, $key)] = $date;
            }
        }

        $people = Employee::query()->where('is_active', true)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->where(fn ($q) => $q->where('share_birthday', true)->orWhere('user_id', $viewer->id))
            ->whereIn('birthday_token', array_keys($dates))
            ->orderBy('full_name')->orderBy('id')
            ->get(['full_name', 'user_id', 'birthday_token']);

        $calendar = [];
        $colleagues = [];
        $mine = false;
        foreach ($people as $person) {
            $date = $dates[$person->birthday_token];
            $own = (int) $person->user_id === (int) $viewer->id;
            if (substr($date, 0, 7) === $month->format('Y-m')) {
                $calendar[$date][] = $own ? 'You' : $person->full_name;
            }
            if (substr($date, 5) === $today->format('m-d')) {
                if ($own) {
                    $mine = true;
                } else {
                    $colleagues[] = $person->full_name;
                }
            }
        }

        return ['birthdays' => $calendar, 'birthdayToday' => $mine, 'birthdayPeers' => $colleagues];
    }
}
