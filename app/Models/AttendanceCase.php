<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceCase extends Model
{
    public const ORIGINAL_LEAD_ONLY = ['missing_in', 'missing_out'];

    public const KINDS = [
        'leave_cancel'=>'Leave cancellation', 'schedule'=>'Schedule change', 'late_in'=>'Late Clock In unlock', 'missing_in'=>'Missing Clock In', 'missing_out'=>'Missing Clock Out',
        'correction'=>'Attendance time correction', 'hours'=>'Insufficient hours explanation', 'evidence'=>'GPS / camera incident', 'rest_work'=>'Rest-day work', 'oncall'=>'On-call activity',
    ];
    protected $guarded = ['id'];
    protected function casts(): array
    {
        return ['attendance_snapshot'=>'array','claimed_in'=>'immutable_datetime','proposed_roster'=>'array','work_date'=>'immutable_date','scheduled_start'=>'immutable_datetime','claimed_out'=>'immutable_datetime','emergency'=>'boolean'];
    }
    public function history() { return $this->hasMany(MasterAuditLog::class,'record_id')->where('entity','attendance_cases')->orderBy('id'); }
    public function shift() { return $this->belongsTo(ShiftAssignment::class,'shift_assignment_id'); }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function team() { return $this->belongsTo(Team::class); }
    public function activities() { return $this->hasMany(AttendanceActivity::class); }
}
