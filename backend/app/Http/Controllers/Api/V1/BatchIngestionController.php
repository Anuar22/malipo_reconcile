<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ProcessWebhookAction;
use App\DTOs\NormalizedWebhookPayload;
use App\Http\Controllers\Controller;
use App\Services\BatchPaymentParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BatchIngestionController extends Controller
{
    public function __invoke(
        Request $request,
        BatchPaymentParser $parser,
        ProcessWebhookAction $processWebhookAction
    ): JsonResponse {
        $validated = $request->validate([
            'workspace_id' => ['required', 'uuid', 'exists:workspaces,id'],
            'format' => ['required', 'in:sms,csv'],
            'default_rail' => ['nullable', 'in:mpesa,mixx_yas,airtel_money,control_number'],
            'payload' => ['required', 'string'],
        ]);

        $items = $parser->parse(
            $validated['format'],
            $validated['payload'],
            $validated['default_rail'] ?? 'mpesa'
        );

        $results = [];
        foreach ($items as $item) {
            $dto = new NormalizedWebhookPayload(
                workspaceId: $validated['workspace_id'],
                provider: 'batch_' . $validated['format'],
                rail: $item['rail'],
                providerTxId: $item['provider_tx_id'],
                externalRef: $item['external_ref'],
                status: $item['status'],
                grossAmount: $item['gross_amount'],
                feeAmount: $item['fee_amount'],
                occurredAt: Carbon::now(),
                rawPayload: [
                    'source' => 'batch_' . $validated['format'],
                    'raw_line' => $item['raw_line'],
                ]
            );

            $outcome = $processWebhookAction->execute($dto);
            $results[] = [
                'provider_tx_id' => $item['provider_tx_id'],
                'rail' => $item['rail'],
                'gross_amount' => $item['gross_amount'],
                'external_ref' => $item['external_ref'],
                'outcome' => $outcome,
            ];
        }

        return response()->json([
            'parsed_count' => count($results),
            'results' => $results,
        ]);
    }
}
