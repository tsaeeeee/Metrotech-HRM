<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TimesheetCorrection extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected function casts(): array { return ['work_date'=>'immutable_date', 'proposed_in_utc'=>'immutable_datetime', 'proposed_out_utc'=>'immutable_datetime', 'created_at'=>'immutable_datetime']; }
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
