<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentIntent extends Model
{
    use HasUuids;

    protected $fillable = [
        'workspace_id',
        'external_ref',
        'channel_type',
        'expected_amount',
        'paid_gross_amount',
        'customer_phone',
        'status',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'integer',
            'paid_gross_amount' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(ReconciliationException::class);
    }

    public function isTerminalPaid(): bool
    {
        return in_array($this->status, ['paid', 'overpaid'], true);
    }
}
