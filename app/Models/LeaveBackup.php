<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveBackup extends Model {
    protected $guarded=['id'];
    protected function casts(): array { return ['work_date'=>'immutable_date']; }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function assigner() { return $this->belongsTo(User::class,'assigned_by'); }
}
