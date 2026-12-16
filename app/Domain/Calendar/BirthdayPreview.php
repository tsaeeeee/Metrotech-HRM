<?php

namespace App\Domain\Calendar;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * A self-only UI preview. Never modifies employee NIK, birthday tokens,
 * birthday visibility, calendar notes or the daily animation cache.
 */
final class BirthdayPreview
{
    public static function enabled(Request $request): bool
    {
        return $request->isMethod('GET')
            && $request->user()?->is_active === true
            && $request->boolean('birthday_preview')
            && !$request->prefetch();
    }

    public static function calendar(array $data, CarbonImmutable $month, CarbonImmutable $today): array
    {
        $data['birthdayToday'] = true;

        if ($month->isSameMonth($today)) {
            $date = $today->toDateString();
            $data['birthdays'][$date] = array_values(array_unique(
                [...($data['birthdays'][$date] ?? []), 'You']
            ));
        }

        return $data;
    }
}
