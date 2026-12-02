<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class CalendarConnection extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['access_token','refresh_token','google_subject'];
    protected function casts(): array
    {
        return ['access_token'=>'encrypted','refresh_token'=>'encrypted','expires_at'=>'immutable_datetime',
            'synced_at'=>'immutable_datetime','calendar_ids'=>'array','available_calendars'=>'array'];
    }
    public function user() { return $this->belongsTo(User::class); }
}
