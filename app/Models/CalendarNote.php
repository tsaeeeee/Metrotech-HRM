<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CalendarNote extends Model
{
    use SoftDeletes;
    protected $guarded = ['id'];
    protected function casts(): array
    {
        return ['note_date'=>'immutable_date','google_time'=>'array','remote_copy'=>'array','conflict'=>'boolean'];
    }
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->title,$this->content ?? '',$this->note_date->toDateString(),$this->google_time], JSON_THROW_ON_ERROR));
    }
}
