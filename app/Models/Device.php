<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    protected $fillable = ['code', 'name', 'type', 'priority', 'is_on', 'state_confirmed_at'];

    protected $casts = [
        'is_on' => 'boolean',
        'priority' => 'integer',
        'state_confirmed_at' => 'datetime',
    ];

    public function commands(): HasMany
    {
        return $this->hasMany(DeviceCommand::class);
    }
}
