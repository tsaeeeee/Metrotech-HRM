<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveRequest extends Model
{
    public const TYPES = ['annual'=>'Annual leave', 'sick'=>'Sick leave', 'permission'=>'Permission', 'unpaid'=>'Unpaid leave', 'menstrual'=>'Menstrual leave', 'maternity'=>'Maternity leave', 'miscarriage'=>'Miscarriage recovery', 'marriage'=>'Marriage', 'child_marriage'=>'Child’s marriage', 'child_circumcision'=>'Child’s circumcision', 'child_baptism'=>'Child’s baptism', 'paternity_birth'=>'Wife giving birth', 'paternity_miscarriage'=>'Wife’s miscarriage', 'bereavement_family'=>'Bereavement · immediate family', 'bereavement_household'=>'Bereavement · household family', 'religious'=>'Religious obligation', 'state_duty'=>'State duty'];
    protected $guarded = ['id'];
    protected function casts(): array { return ['date_from'=>'immutable_date', 'date_to'=>'immutable_date', 'schedule_backup'=>'array', 'annual_work_dates'=>'array', 'entitlement_dates'=>'array', 'event_date'=>'immutable_date', 'basis_verified'=>'boolean']; }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function team() { return $this->belongsTo(Team::class); }
    public function events() { return $this->hasMany(WorkflowEvent::class)->orderBy('id'); }
    public function scopeCovering($query, string $date) { return $query->where('status', 'approved')->whereDate('date_from', '<=', $date)->whereDate('date_to', '>=', $date); }
}
