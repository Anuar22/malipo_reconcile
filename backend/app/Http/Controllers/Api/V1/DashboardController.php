<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Models\PaymentIntent;
use App\Models\ReconciliationException;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function workspaces(): JsonResponse
    {
        $workspaces = Workspace::orderBy('created_at')->get();

        return response()->json([
            'data' => $workspaces,
        ]);
    }

    public function storeWorkspace(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'currency' => ['nullable', 'string', 'size:3'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ]);

        $workspace = Workspace::create([
            'name' => $validated['name'],
            'currency' => strtoupper($validated['currency'] ?? 'TZS'),
            'timezone' => $validated['timezone'] ?? 'Africa/Dar_es_Salaam',
        ]);

        return response()->json(['data' => $workspace], 201);
    }

    public function summary(Request $request): JsonResponse
    {
        $workspaceId = $request->query('workspace_id');
        $workspace = $workspaceId
            ? Workspace::find($workspaceId)
            : Workspace::orderBy('created_at')->first();

        if (! $workspace) {
            return response()->json([
                'workspace' => null,
                'metrics' => [
                    'gross_collected' => 0,
                    'total_fees' => 0,
                    'net_settled' => 0,
                    'open_exceptions' => 0,
                ],
                'intents' => [],
                'ledger' => [],
                'exceptions' => [],
            ]);
        }

        $ledger = LedgerEntry::where('workspace_id', $workspace->id)
            ->orderByDesc('settled_at')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $grossCollected = (int) LedgerEntry::where('workspace_id', $workspace->id)->sum('gross_amount');
        $totalFees = (int) LedgerEntry::where('workspace_id', $workspace->id)->sum('fee_amount');
        $netSettled = (int) LedgerEntry::where('workspace_id', $workspace->id)->sum('net_amount');

        $exceptions = ReconciliationException::where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $openExceptions = ReconciliationException::where('workspace_id', $workspace->id)
            ->where('status', 'open')
            ->count();

        $intents = PaymentIntent::where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json([
            'workspace' => $workspace,
            'metrics' => [
                'gross_collected' => $grossCollected,
                'total_fees' => $totalFees,
                'net_settled' => $netSettled,
                'open_exceptions' => $openExceptions,
            ],
            'intents' => $intents,
            'ledger' => $ledger,
            'exceptions' => $exceptions,
        ]);
    }

    public function storeIntent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workspace_id' => ['required', 'uuid', 'exists:workspaces,id'],
            'external_ref' => ['required', 'string', 'max:100'],
            'channel_type' => ['required', 'in:ussd_push,control_number,sms_import,csv_import'],
            'expected_amount' => ['required', 'integer', 'min:1'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
        ]);

        $intent = PaymentIntent::create([
            'workspace_id' => $validated['workspace_id'],
            'external_ref' => $validated['external_ref'],
            'channel_type' => $validated['channel_type'],
            'expected_amount' => (int) $validated['expected_amount'],
            'paid_gross_amount' => 0,
            'customer_phone' => $validated['customer_phone'] ?? null,
            'status' => 'pending',
            'idempotency_key' => 'idem-' . Str::uuid(),
        ]);

        return response()->json(['data' => $intent], 201);
    }
}
