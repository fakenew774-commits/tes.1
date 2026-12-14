<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EnergyReading extends Model
{
    protected $fillable = [
        'device_id', 'voltage', 'current', 'power', 'energy_kwh', 'recorded_at',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
    ];
}