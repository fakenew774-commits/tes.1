<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProtectionEvent extends Model
{
    protected $fillable = ['event_type', 'message', 'reset_by', 'reset_at'];

    protected $casts = ['reset_at' => 'datetime'];

    public function resetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reset_by');
    }
}
