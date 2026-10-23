<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveCaseAllowance extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['event_date'=>'immutable_date','period_from'=>'immutable_date','period_to'=>'immutable_date']; }
    public function employee() { return $this->belongsTo(Employee::class); }
}
