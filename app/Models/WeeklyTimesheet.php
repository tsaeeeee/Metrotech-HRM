<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WeeklyTimesheet extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['week_start'=>'immutable_date', 'snapshot'=>'array', 'returned_dates'=>'array', 'approved_at'=>'immutable_datetime']; }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function team() { return $this->belongsTo(Team::class); }
    public function corrections() { return $this->hasMany(TimesheetCorrection::class); }
    public function events() { return $this->hasMany(WorkflowEvent::class)->orderBy('id'); }
}
