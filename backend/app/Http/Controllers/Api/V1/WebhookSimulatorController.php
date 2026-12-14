<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payments\Actions\ProcessWebhookAction;
use App\Domain\Payments\DTOs\NormalizedWebhookPayload;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebhookSimulatorController extends Controller
{
    public function __invoke(Request $request, ProcessWebhookAction $processWebhook): JsonResponse
    {
        $validated = $request->validate([
            'workspace_id' => ['required', 'uuid', 'exists:workspaces,id'],
            'provider' => ['nullable', 'string', 'max:40'],
            'rail' => ['required', 'in:mpesa,mixx_yas,airtel_money,control_number'],
            'provider_tx_id' => ['nullable', 'string', 'max:120'],
            'status' => ['required', 'in:succeeded,failed,expired'],
            'gross_amount' => ['required', 'integer', 'min:0'],
            'fee_amount' => ['nullable', 'integer', 'min:0'],
            'external_ref' => ['nullable', 'string', 'max:100'],
            'attempt_id' => ['nullable', 'uuid'],
            'payer_phone' => ['nullable', 'string', 'max:20'],
            'settled_at' => ['nullable', 'date'],
        ]);

        $provider = $validated['provider'] ?? 'simulator';
        $providerTxId = $validated['provider_tx_id'] ?? ('TX-' . strtoupper(Str::random(12)));
        $feeAmount = (int) ($validated['fee_amount'] ?? 0);

        $dto = new NormalizedWebhookPayload(
            workspaceId: $validated['workspace_id'],
            provider: $provider,
            rail: $validated['rail'],
            providerTxId: $providerTxId,
            status: $validated['status'],
            grossAmount: (int) $validated['gross_amount'],
            feeAmount: $feeAmount,
            externalRef: $validated['external_ref'] ?? null,
            attemptId: $validated['attempt_id'] ?? null,
            payerPhone: $validated['payer_phone'] ?? null,
            settledAt: isset($validated['settled_at'])
                ? CarbonImmutable::parse($validated['settled_at'])
                : CarbonImmutable::now(),
            rawPayload: $request->all(),
        );

        $result = $processWebhook->execute($dto, signatureValid: true);

        return response()->json([
            'provider_tx_id' => $providerTxId,
            'result' => $result,
        ], 200);
    }
}
