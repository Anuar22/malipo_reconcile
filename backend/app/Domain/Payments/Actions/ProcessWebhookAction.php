<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Payments\DTOs\NormalizedWebhookPayload;
use App\Models\IngestionEvent;
use App\Models\LedgerEntry;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\ReconciliationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ProcessWebhookAction
{
    public function execute(NormalizedWebhookPayload $dto, bool $signatureValid): array
    {
        try {
            $event = IngestionEvent::create([
                'workspace_id' => $dto->workspaceId,
                'source_type' => 'webhook',
                'provider' => $dto->provider,
                'event_key' => $dto->providerTxId,
                'signature_valid' => $signatureValid,
                'payload' => $dto->rawPayload,
                'processing_status' => 'received',
            ]);
        } catch (UniqueConstraintViolationException) {
            return ['status' => 'ignored_duplicate', 'provider_tx_id' => $dto->providerTxId];
        }

        return DB::transaction(function () use ($dto, $event) {
            $attempt = $this->findAndLockAttempt($dto);
            $intent = $this->findAndLockIntent($dto, $attempt);

            if ($dto->status !== 'succeeded') {
                if ($attempt && $attempt->status !== 'succeeded') {
                    $attempt->update([
                        'status' => $dto->status,
                        'provider_tx_id' => $dto->providerTxId,
                        'raw_response' => $dto->rawPayload,
                    ]);
                }

                if ($intent && ! $intent->isTerminalPaid() && $intent->paid_gross_amount === 0) {
                    $intent->update(['status' => $dto->status]);
                }

                $event->update([
                    'processing_status' => 'processed',
                    'processed_at' => now(),
                ]);

                return ['status' => 'processed_non_success', 'outcome' => $dto->status];
            }

            $ledgerEntry = LedgerEntry::create([
                'workspace_id' => $dto->workspaceId,
                'payment_intent_id' => $intent?->id,
                'payment_attempt_id' => $attempt?->id,
                'provider' => $dto->provider,
                'rail' => $dto->rail,
                'provider_tx_id' => $dto->providerTxId,
                'entry_type' => 'collection',
                'gross_amount' => $dto->grossAmount,
                'fee_amount' => $dto->feeAmount,
                'net_amount' => $dto->netAmount(),
                'settled_at' => $dto->settledAt,
            ]);

            if ($attempt) {
                $attempt->update([
                    'status' => 'succeeded',
                    'provider_tx_id' => $dto->providerTxId,
                    'raw_response' => $dto->rawPayload,
                ]);
            }

            if (! $intent) {
                ReconciliationException::create([
                    'workspace_id' => $dto->workspaceId,
                    'ingestion_event_id' => $event->id,
                    'exception_type' => 'unmatched_incoming',
                    'expected_amount' => null,
                    'received_amount' => $dto->grossAmount,
                    'discrepancy_amount' => $dto->grossAmount,
                ]);

                $event->update(['processing_status' => 'processed', 'processed_at' => now()]);

                return ['status' => 'unmatched_incoming', 'ledger_id' => $ledgerEntry->id];
            }

            if ($intent->isTerminalPaid()) {
                ReconciliationException::create([
                    'workspace_id' => $dto->workspaceId,
                    'payment_intent_id' => $intent->id,
                    'ingestion_event_id' => $event->id,
                    'exception_type' => 'duplicate_payment',
                    'expected_amount' => $intent->expected_amount,
                    'received_amount' => $dto->grossAmount,
                    'discrepancy_amount' => $dto->grossAmount,
                ]);

                $event->update(['processing_status' => 'processed', 'processed_at' => now()]);

                return ['status' => 'duplicate_payment_flagged', 'intent_id' => $intent->id];
            }

            $newPaidGross = $intent->paid_gross_amount + $dto->grossAmount;
            $diff = $newPaidGross - $intent->expected_amount;

            if ($diff === 0) {
                $intent->update([
                    'paid_gross_amount' => $newPaidGross,
                    'status' => 'paid',
                ]);
                $outcome = 'reconciled_paid';
            } elseif ($diff < 0) {
                $intent->update([
                    'paid_gross_amount' => $newPaidGross,
                    'status' => 'partial',
                ]);

                ReconciliationException::create([
                    'workspace_id' => $dto->workspaceId,
                    'payment_intent_id' => $intent->id,
                    'ingestion_event_id' => $event->id,
                    'exception_type' => 'underpayment',
                    'expected_amount' => $intent->expected_amount,
                    'received_amount' => $newPaidGross,
                    'discrepancy_amount' => abs($diff),
                ]);
                $outcome = 'underpayment_flagged';
            } else {
                $intent->update([
                    'paid_gross_amount' => $newPaidGross,
                    'status' => 'overpaid',
                ]);

                ReconciliationException::create([
                    'workspace_id' => $dto->workspaceId,
                    'payment_intent_id' => $intent->id,
                    'ingestion_event_id' => $event->id,
                    'exception_type' => 'overpayment',
                    'expected_amount' => $intent->expected_amount,
                    'received_amount' => $newPaidGross,
                    'discrepancy_amount' => $diff,
                ]);
                $outcome = 'overpayment_flagged';
            }

            $event->update([
                'processing_status' => 'processed',
                'processed_at' => now(),
            ]);

            return [
                'status' => $outcome,
                'intent_id' => $intent->id,
                'paid_gross_amount' => $newPaidGross,
                'net_settled' => $dto->netAmount(),
            ];
        });
    }

    private function findAndLockAttempt(NormalizedWebhookPayload $dto): ?PaymentAttempt
    {
        if (! $dto->attemptId) {
            return null;
        }

        return PaymentAttempt::where('id', $dto->attemptId)
            ->lockForUpdate()
            ->first();
    }

    private function findAndLockIntent(NormalizedWebhookPayload $dto, ?PaymentAttempt $attempt): ?PaymentIntent
    {
        if ($attempt) {
            return PaymentIntent::where('id', $attempt->payment_intent_id)
                ->lockForUpdate()
                ->first();
        }

        if ($dto->externalRef) {
            return PaymentIntent::where('workspace_id', $dto->workspaceId)
                ->where('external_ref', $dto->externalRef)
                ->lockForUpdate()
                ->first();
        }

        return null;
    }
}
