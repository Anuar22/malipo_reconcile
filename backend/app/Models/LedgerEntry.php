<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    use HasUuids;

    protected $fillable = [
        'workspace_id',
        'payment_intent_id',
        'payment_attempt_id',
        'provider',
        'rail',
        'provider_tx_id',
        'entry_type',
        'gross_amount',
        'fee_amount',
        'net_amount',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'integer',
            'fee_amount' => 'integer',
            'net_amount' => 'integer',
            'settled_at' => 'datetime',
        ];
    }
}
