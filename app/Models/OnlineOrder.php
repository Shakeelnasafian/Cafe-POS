<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineOrder extends Model
{
    protected $guarded = [];

    protected $casts = [
        'items' => 'array', 'subtotal' => 'float', 'delivery_charge' => 'float', 'total' => 'float', 'lat' => 'float', 'lng' => 'float', 'km' => 'float',
        'accepted_at' => 'datetime', 'sent_at' => 'datetime', 'finished_at' => 'datetime', 'emailed_at' => 'datetime',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function number(): string
    {
        return 'W-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
