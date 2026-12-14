<?php

namespace App\Domain\Payments\Contracts;

use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;

interface PaymentGatewayInterface
{
    public function providerName(): string;

    public function initiatePayment(PaymentIntent $intent, string $rail, array $options = []): PaymentAttempt;

    public function checkStatus(PaymentAttempt $attempt): array;
}
