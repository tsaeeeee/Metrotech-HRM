<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PayrollEvent extends Model
{
    public const UPDATED_AT = null;
    protected $guarded = ['id'];
    protected $hidden = ['note'];
    protected function casts(): array { return ['note'=>'encrypted']; }
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
