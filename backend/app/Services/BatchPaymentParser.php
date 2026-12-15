<?php

namespace App\Services;

class BatchPaymentParser
{
    /**
     * Parse raw SMS text (one or more SMS messages separated by blank lines or newlines)
     * or CSV rows into normalized payment items.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $format, string $rawPayload, string $defaultRail = 'mpesa'): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawPayload)) ?: [];
        $items = [];

        foreach ($lines as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if ($format === 'csv') {
                // Skip optional CSV header row
                if ($index === 0 && stripos($line, 'provider_tx_id') !== false) {
                    continue;
                }

                $cols = str_getcsv($line);
                if (count($cols) < 3) {
                    continue;
                }

                $rail = trim((string) ($cols[0] ?? $defaultRail)) ?: $defaultRail;
                $txId = trim((string) ($cols[1] ?? ''));
                $gross = (int) preg_replace('/[^\d]/', '', (string) ($cols[2] ?? '0'));
                $fee = (int) preg_replace('/[^\d]/', '', (string) ($cols[3] ?? '0'));
                $extRef = isset($cols[4]) && trim((string) $cols[4]) !== '' ? trim((string) $cols[4]) : null;
                $status = isset($cols[5]) && trim((string) $cols[5]) !== '' ? trim((string) $cols[5]) : 'succeeded';

                if ($txId === '') {
                    $txId = 'CSV-' . strtoupper(substr(md5($line . $index), 0, 10));
                }

                $items[] = [
                    'rail' => $rail,
                    'status' => $status,
                    'gross_amount' => $gross,
                    'fee_amount' => $fee,
                    'external_ref' => $extRef,
                    'provider_tx_id' => $txId,
                    'raw_line' => $line,
                ];
            } else {
                // SMS heuristic parser for Tanzanian mobile money / USSD alerts
                $rail = $this->detectRail($line, $defaultRail);
                $txId = $this->extractTxId($line) ?? ('SMS-' . strtoupper(substr(md5($line), 0, 10)));
                $gross = $this->extractAmount($line);
                $fee = $this->extractFee($line);
                $extRef = $this->extractReference($line);

                $items[] = [
                    'rail' => $rail,
                    'status' => 'succeeded',
                    'gross_amount' => $gross,
                    'fee_amount' => $fee,
                    'external_ref' => $extRef,
                    'provider_tx_id' => $txId,
                    'raw_line' => $line,
                ];
            }
        }

        return $items;
    }

    private function detectRail(string $text, string $fallback): string
    {
        $lower = strtolower($text);
        if (str_contains($lower, 'm-pesa') || str_contains($lower, 'mpesa') || str_contains($lower, 'vodacom')) {
            return 'mpesa';
        }
        if (str_contains($lower, 'mixx') || str_contains($lower, 'yas') || str_contains($lower, 'tigo')) {
            return 'mixx_yas';
        }
        if (str_contains($lower, 'airtel')) {
            return 'airtel_money';
        }
        if (str_contains($lower, 'control') || str_contains($lower, 'gepg') || str_contains($lower, 'zanmalipo')) {
            return 'control_number';
        }

        return $fallback;
    }

    private function extractTxId(string $text): ?string
    {
        // Matches typical receipt/transaction IDs like MP261215.1022.A12345 or TXN123456
        if (preg_match('/\b([A-Z]{2,4}\d{4,}[\.\w-]*)\b/', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    private function extractAmount(string $text): int
    {
        // Looks for TZS / Tshs followed by digits & commas (e.g., TZS 150,000 or Tsh 25000)
        if (preg_match('/(?:tzs|tshs|tsh)\s*[:\-]?\s*([\d,]+(?:\.\d+)?)/i', $text, $m)) {
            return (int) round((float) str_replace(',', '', $m[1]));
        }

        // Fallback: first number of 3+ digits
        if (preg_match('/\b(\d[\d,]{2,})\b/', $text, $m)) {
            return (int) str_replace(',', '', $m[1]);
        }

        return 0;
    }

    private function extractFee(string $text): int
    {
        if (preg_match('/(?:fee|charge|cost)\s*(?:of\s*)?(?:tzs|tshs|tsh)?\s*[:\-]?\s*([\d,]+(?:\.\d+)?)/i', $text, $m)) {
            return (int) round((float) str_replace(',', '', $m[1]));
        }

        return 0;
    }

    private function extractReference(string $text): ?string
    {
        // Matches REF: INV-1001 or Ref INV1001 or Order #ORD-99
        if (preg_match('/\b(?:ref|reference|order|inv|acct|account)\s*[:#\-]?\s*([A-Z0-9_-]{3,30})\b/i', $text, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }
}
