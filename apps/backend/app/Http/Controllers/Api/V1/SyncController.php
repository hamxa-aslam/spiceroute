<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SyncBatch;
use App\Models\SyncConflict;
use App\Models\SyncDevice;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SyncController extends Controller
{
    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'platform' => ['nullable', 'string', 'max:50'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ]);

        $device = SyncDevice::query()->updateOrCreate(
            ['device_id' => $data['device_id']],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'last_seen_at' => now(),
            ]
        );

        return response()->json(['data' => $device], 201);
    }

    public function devices(Request $request): JsonResponse
    {
        $devices = SyncDevice::query()
            ->where('user_id', $request->user()->id)
            ->latest('last_seen_at')
            ->get();

        return response()->json(['data' => $devices]);
    }

    public function push(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'batch_uuid' => ['required', 'uuid'],
            'items' => ['sometimes', 'array'],
            'items.*.entity_type' => ['required_with:items', 'string', 'max:100'],
            'items.*.client_uuid' => ['required_with:items', 'uuid'],
            'items.*.payload' => ['sometimes', 'array'],
            'items.*.base_updated_at' => ['nullable', 'string'],
        ]);

        $device = SyncDevice::query()->where('device_id', $data['device_id'])->first();
        if (! $device || (int) $device->user_id !== (int) $request->user()->id) {
            throw ValidationException::withMessages(['device_id' => ['Unknown or unauthorized device.']]);
        }

        $existingBatch = SyncBatch::query()->where('batch_uuid', $data['batch_uuid'])->first();
        if ($existingBatch) {
            return response()->json([
                'data' => $existingBatch,
                'idempotent' => true,
            ]);
        }

        $result = DB::transaction(function () use ($data, $device) {
            $batch = SyncBatch::query()->create([
                'device_id' => $device->id,
                'batch_uuid' => $data['batch_uuid'],
                'pushed_at' => now(),
                'status' => 'processed',
                'summary' => ['received' => count($data['items'] ?? []), 'duplicates' => 0, 'conflicts' => 0, 'accepted' => 0],
            ]);

            $duplicates = 0;
            $conflicts = 0;
            $accepted = 0;
            $itemResults = [];

            foreach (($data['items'] ?? []) as $item) {
                $entityType = $item['entity_type'];
                $clientUuid = $item['client_uuid'];
                $payload = $item['payload'] ?? [];

                $duplicateConflict = SyncConflict::query()
                    ->where('device_id', $device->id)
                    ->where('entity_type', $entityType)
                    ->where('client_uuid', $clientUuid)
                    ->exists();

                $duplicateBatch = SyncBatch::query()
                    ->where('device_id', $device->id)
                    ->where('id', '!=', $batch->id)
                    ->get()
                    ->contains(function (SyncBatch $b) use ($clientUuid): bool {
                        $uuids = $b->summary['processed_client_uuids'] ?? [];

                        return in_array($clientUuid, is_array($uuids) ? $uuids : [], true);
                    });

                if ($duplicateConflict || $duplicateBatch) {
                    $duplicates++;
                    $itemResults[] = ['client_uuid' => $clientUuid, 'entity_type' => $entityType, 'status' => 'duplicate'];

                    continue;
                }

                // BD-010 proposed: do not silently discard. If client flags conflict or server has unresolved conflict, record it.
                $hasConflict = ! empty($payload['_conflict']) || ! empty($item['base_updated_at']) && ! empty($payload['server_updated_at'])
                    && $item['base_updated_at'] !== $payload['server_updated_at'];

                if ($hasConflict) {
                    SyncConflict::query()->create([
                        'device_id' => $device->id,
                        'entity_type' => $entityType,
                        'client_uuid' => $clientUuid,
                        'payload' => $payload,
                        'server_state' => $payload['server_state'] ?? null,
                        'status' => 'unresolved',
                    ]);
                    $conflicts++;
                    $itemResults[] = ['client_uuid' => $clientUuid, 'entity_type' => $entityType, 'status' => 'conflict'];

                    continue;
                }

                $accepted++;
                $itemResults[] = ['client_uuid' => $clientUuid, 'entity_type' => $entityType, 'status' => 'accepted'];
            }

            $processedUuids = collect($data['items'] ?? [])->pluck('client_uuid')->values()->all();
            $batch->update([
                'status' => $conflicts > 0 ? 'partial' : 'processed',
                'summary' => [
                    'received' => count($data['items'] ?? []),
                    'duplicates' => $duplicates,
                    'conflicts' => $conflicts,
                    'accepted' => $accepted,
                    'processed_client_uuids' => $processedUuids,
                    'items' => $itemResults,
                ],
            ]);

            $device->update(['last_seen_at' => now()]);

            return $batch->fresh();
        });

        return response()->json(['data' => $result, 'idempotent' => false], 201);
    }

    public function pull(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'cursor' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $device = SyncDevice::query()->where('device_id', $data['device_id'])->first();
        if (! $device || (int) $device->user_id !== (int) $request->user()->id) {
            throw ValidationException::withMessages(['device_id' => ['Unknown or unauthorized device.']]);
        }

        $limit = $data['limit'] ?? 100;
        $cursor = $data['cursor'] ?? $device->last_pull_cursor ?? '1970-01-01T00:00:00Z';
        $cursorTime = date('Y-m-d H:i:s', strtotime($cursor) ?: 0);

        // Conservative pull: return sync-relevant records updated since cursor.
        $changes = [
            'customers' => Customer::query()->where('updated_at', '>', $cursorTime)->orderBy('updated_at')->limit($limit)->get(),
            'products' => Product::query()->where('updated_at', '>', $cursorTime)->orderBy('updated_at')->limit($limit)->get(['id', 'name', 'sku', 'is_active', 'updated_at']),
            'sales_invoices' => SalesInvoice::query()->where('updated_at', '>', $cursorTime)->orderBy('updated_at')->limit($limit)->get(['id', 'invoice_no', 'customer_id', 'total', 'paid_amount', 'balance', 'payment_status', 'status', 'updated_at']),
            'payments' => Payment::query()->where('updated_at', '>', $cursorTime)->orderBy('updated_at')->limit($limit)->get(['id', 'payment_no', 'customer_id', 'invoice_id', 'amount', 'status', 'updated_at']),
        ];

        $nextCursor = now()->toIso8601String();
        $device->update(['last_seen_at' => now(), 'last_pull_cursor' => $nextCursor]);

        return response()->json([
            'data' => $changes,
            'cursor' => $nextCursor,
            'previous_cursor' => $cursor,
        ]);
    }

    public function conflicts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', 'string', 'in:unresolved,resolved,discarded'],
        ]);

        $query = SyncConflict::query()->with('device');
        if (! empty($data['device_id'])) {
            $device = SyncDevice::query()->where('device_id', $data['device_id'])->first();
            if (! $device || (int) $device->user_id !== (int) $request->user()->id) {
                throw ValidationException::withMessages(['device_id' => ['Unknown or unauthorized device.']]);
            }
            $query->where('device_id', $device->id);
        } else {
            $deviceIds = SyncDevice::query()->where('user_id', $request->user()->id)->pluck('id');
            $query->whereIn('device_id', $deviceIds);
        }

        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        return response()->json($query->latest('id')->paginate(50));
    }

    public function resolveConflict(Request $request, SyncConflict $syncConflict): JsonResponse
    {
        $device = $syncConflict->device;
        $canResolve = $device && (int) $device->user_id === (int) $request->user()->id;
        if (! $canResolve) {
            Gate::authorize('settings.manage');
        }

        $data = $request->validate([
            'status' => ['required', 'string', 'in:resolved,discarded'],
            'resolution_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = $syncConflict->toArray();
        $syncConflict->update([
            'status' => $data['status'],
            'resolution_note' => $data['resolution_note'] ?? null,
            'resolved_by' => $request->user()->id,
        ]);

        AuditLogger::log('sync_conflict.resolved', $syncConflict, $old, $syncConflict->fresh()->toArray());

        return response()->json(['data' => $syncConflict->fresh()]);
    }
}
