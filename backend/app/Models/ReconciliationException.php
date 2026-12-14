<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ReconciliationException extends Model
{
    use HasUuids;

    protected $fillable = [
        'workspace_id',
        'payment_intent_id',
        'ingestion_event_id',
        'exception_type',
        'expected_amount',
        'received_amount',
        'discrepancy_amount',
        'status',
        'resolution_notes',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'integer',
            'received_amount' => 'integer',
            'discrepancy_amount' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }
}
