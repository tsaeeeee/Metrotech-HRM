<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveRequest extends Model
{
    public const TYPES = ['annual'=>'Annual leave', 'sick'=>'Sick leave', 'permission'=>'Permission', 'unpaid'=>'Unpaid leave'];
    protected $guarded = ['id'];
    protected function casts(): array { return ['date_from'=>'immutable_date', 'date_to'=>'immutable_date', 'schedule_backup'=>'array']; }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function team() { return $this->belongsTo(Team::class); }
    public function events() { return $this->hasMany(WorkflowEvent::class)->orderBy('id'); }
    public function scopeCovering($query, string $date) { return $query->where('status', 'approved')->whereDate('date_from', '<=', $date)->whereDate('date_to', '>=', $date); }
}
