<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceActivity extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['started_at'=>'immutable_datetime','ended_at'=>'immutable_datetime']; }
}
