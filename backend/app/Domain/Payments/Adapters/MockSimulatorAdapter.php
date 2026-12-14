<?php

namespace App\Domain\Payments\Adapters;

use App\Domain\Payments\Contracts\PaymentGatewayInterface;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use Illuminate\Support\Str;

class MockSimulatorAdapter implements PaymentGatewayInterface
{
    public function providerName(): string
    {
        return 'simulator';
    }

    public function initiatePayment(PaymentIntent $intent, string $rail, array $options = []): PaymentAttempt
    {
        $amount = (int) ($options['amount'] ?? $intent->expected_amount);

        $requestPayload = [
            'intent_id' => $intent->id,
            'external_ref' => $intent->external_ref,
            'rail' => $rail,
            'amount' => $amount,
            'phone' => $intent->customer_phone,
        ];

        $responsePayload = [
            'simulated' => true,
            'gateway_ref' => 'SIM-' . strtoupper(Str::random(10)),
            'status' => 'pending',
        ];

        return PaymentAttempt::create([
            'payment_intent_id' => $intent->id,
            'provider' => $this->providerName(),
            'rail' => $rail,
            'provider_tx_id' => null,
            'requested_amount' => $amount,
            'status' => 'pending',
            'raw_request' => $requestPayload,
            'raw_response' => $responsePayload,
        ]);
    }

    public function checkStatus(PaymentAttempt $attempt): array
    {
        return [
            'attempt_id' => $attempt->id,
            'status' => $attempt->status,
            'provider_tx_id' => $attempt->provider_tx_id,
        ];
    }
}