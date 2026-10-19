<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Worksite extends Model
{
    protected $fillable = [
        'code', 'name', 'address', 'latitude', 'longitude',
        'geofence_radius_m', 'max_accuracy_m', 'timezone', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'geofence_radius_m' => 'integer',
            'max_accuracy_m' => 'integer',
        ];
    }
}
