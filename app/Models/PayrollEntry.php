<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PayrollEntry extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['payload'];
    protected function casts(): array { return ['payload'=>'encrypted:array', 'approved_at'=>'immutable_datetime', 'paid_at'=>'immutable_datetime', 'delivery_started_at'=>'immutable_datetime', 'emailed_at'=>'immutable_datetime']; }
    public function getReferenceAttribute(): string
    {
        return 'PRF-'.$this->created_at->copy()->setTimezone('Asia/Jakarta')->format('Y-md').'-'.str_pad((string)$this->id,4,'0',STR_PAD_LEFT);
    }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function events() { return $this->hasMany(PayrollEvent::class)->with('actor')->orderByDesc('id'); }
}
