<?php
namespace App\Domain\Calendar;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

final class HolidaySync
{
    public function sync(int $year): void
    {
        if ($year < 2020 || $year > 2100) throw new \InvalidArgumentException('Unsupported year.');
        // Fixed host: no user-supplied URLs or server-side arbitrary URL fetching.
        $response = Http::acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()
            ->get('https://indonesian-holidays.ahrulsyamil.com/holidays/'.$year);
        if (!$response->successful()) throw new \RuntimeException('Holiday provider unavailable.');
        $payload = $response->json();
        Validator::make(is_array($payload) ? $payload : [], [
            'meta.year'=>['required','integer','in:'.$year], 'data'=>['required','array','min:1','max:100'],
            'data.*.date'=>['required','date_format:Y-m-d'],
            'data.*.name'=>['required','string','max:255'],
            'data.*.type'=>['required','in:national_holiday,joint_leave'],
        ])->validate();
        $rows = [];
        foreach ($payload['data'] as $item) {
            if (substr($item['date'],0,4) !== (string) $year) throw new \RuntimeException('Holiday year mismatch.');
            $rows[$item['date'].'|'.$item['name']] = ['holiday_date'=>$item['date'],'name'=>$item['name'],
                'kind'=>$item['type'],'created_at'=>now(),'updated_at'=>now()];
        }
        // Replace only after a complete, non-empty, validated response. Last good data survives outages.
        DB::transaction(function () use ($year, $rows, $payload) {
            DB::table('calendar_holidays')->whereBetween('holiday_date', [$year.'-01-01',$year.'-12-31'])->delete();
            DB::table('calendar_holidays')->insert(array_values($rows));
            DB::table('calendar_holiday_syncs')->updateOrInsert(['year'=>$year], [
                'status'=>'synced','synced_at'=>now(),'sources'=>json_encode($payload['meta']['sources'] ?? []),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
    }
}
