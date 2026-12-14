<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MitigationAction extends Model
{
    protected $fillable = ['device_id', 'stage', 'status', 'due_at', 'cancelled_by'];

    protected $casts = ['due_at' => 'datetime'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
