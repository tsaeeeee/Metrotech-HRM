<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveAllowance extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['period_from'=>'immutable_date','period_to'=>'immutable_date','legacy_reviewed'=>'boolean']; }
    public function employee() { return $this->belongsTo(Employee::class); }
}
