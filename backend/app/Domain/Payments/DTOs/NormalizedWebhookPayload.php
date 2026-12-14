<?php

namespace App\Domain\Payments\DTOs;

use Carbon\CarbonImmutable;

readonly class NormalizedWebhookPayload
{
    public function __construct(
        public string $workspaceId,
        public string $provider,
        public string $rail,
        public string $providerTxId,
        public string $status,
        public int $grossAmount,
        public int $feeAmount,
        public ?string $externalRef,
        public ?string $attemptId,
        public ?string $payerPhone,
        public CarbonImmutable $settledAt,
        public array $rawPayload,
    ) {}

    public function netAmount(): int
    {
        return max(0, $this->grossAmount - $this->feeAmount);
    }
}
