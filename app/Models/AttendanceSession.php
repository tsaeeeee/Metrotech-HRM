<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSession extends Model
{
    public const OPEN = 'open';
    public const VALID = 'valid';
    public const INSUFFICIENT_HOURS = 'insufficient_hours';
    public const NEEDS_REVIEW = 'needs_review';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'clock_in_at_utc' => 'immutable_datetime',
            'clock_out_at_utc' => 'immutable_datetime',
            'elapsed_minutes' => 'integer',
        ];
    }

    // ShiftClock supports these three fixed-offset Indonesian zones. The
    // assignment's work_date remains the immutable roster / approval key.
    public const LOCAL_DAY = "date(clock_in_at_utc, CASE timezone
        WHEN 'Asia/Makassar' THEN '+8 hours' WHEN 'Asia/Jayapura' THEN '+9 hours'
        ELSE '+7 hours' END)";

    public function attendanceDate(): \Carbon\CarbonImmutable
    {
        return $this->clock_in_at_utc->timezone($this->timezone);
    }

    public function scopeClockedBetween($query, string $from, string $to)
    {
        return $query->whereRaw(self::LOCAL_DAY.' BETWEEN ? AND ?', [$from, $to]);
    }

    public function scopeDayCount($query): int
    {
        // A double shift on one local date is two check-ins but one attendance day.
        return $query->reorder()->selectRaw('COUNT(DISTINCT '.self::LOCAL_DAY.') AS days_present')
            ->toBase()->value('days_present') ?? 0;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ShiftAssignment::class, 'shift_assignment_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(AttendanceCase::class,'shift_assignment_id','shift_assignment_id');
    }

    public function isManualEntry(): bool
    {
        return $this->status === 'corrected'
            && $this->requests->contains(fn (AttendanceCase $case) => $case->kind === 'missing_in' && $case->status === 'approved');
    }

    public function pendingCheckout(): ?AttendanceCase
    {
        return $this->requests->first(fn (AttendanceCase $case) =>
            $case->kind === 'missing_out' && in_array($case->status, ['pending', 'reviewed'], true)
        );
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }
}
