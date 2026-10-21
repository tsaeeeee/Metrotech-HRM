<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardNote extends Model
{
    protected $fillable = ['note_date', 'content', 'updated_by'];

    protected function casts(): array
    {
        return ['note_date' => 'date:Y-m-d'];
    }
}
