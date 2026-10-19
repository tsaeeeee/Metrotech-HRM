<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePunch extends Model
{
    public const IN = 'in';
    public const OUT = 'out';

    protected $guarded = ['id'];

    protected $hidden = ['evidence_private_path', 'evidence_sha256'];

    protected function casts(): array
    {
        return [
            'recorded_at_utc' => 'immutable_datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
            'flags' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }
}
