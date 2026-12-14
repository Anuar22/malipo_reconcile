<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class IngestionEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'workspace_id',
        'source_type',
        'provider',
        'event_key',
        'signature_valid',
        'payload',
        'processed_at',
        'processing_status',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
