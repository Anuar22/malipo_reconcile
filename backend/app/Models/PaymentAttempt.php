<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    use HasUuids;

    protected $fillable = [
        'payment_intent_id',
        'provider',
        'rail',
        'provider_tx_id',
        'requested_amount',
        'status',
        'raw_request',
        'raw_response',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'integer',
            'raw_request' => 'array',
            'raw_response' => 'array',
        ];
    }

    public function intent(): BelongsTo
    {
        return $this->belongsTo(PaymentIntent::class, 'payment_intent_id');
    }
}
