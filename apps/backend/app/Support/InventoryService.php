<?php

namespace App\Support;

use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\StockLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Record an inventory movement and update the derived balance atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordMovement(array $data): InventoryMovement
    {
        return DB::transaction(function () use ($data) {
            $locationId = (int) $data['stock_location_id'];
            $variantId = (int) $data['variant_id'];
            $qty = (string) $data['quantity']; // signed decimal string
            $unitCost = (string) ($data['unit_cost'] ?? '0');
            $clientUuid = $data['client_uuid'] ?? null;
            $batchNo = $data['batch_no'] ?? null;
            $expiryDate = $data['expiry_date'] ?? null;

            $variant = ProductVariant::query()->with('stockUnit')->find($variantId);
            $unit = $variant?->stockUnit;
            if ($unit && ! $unit->allow_decimal) {
                $abs = abs((float) $qty);
                if (abs(fmod($abs, 1.0)) > 0.00001) {
                    throw ValidationException::withMessages(['quantity' => ['This unit does not allow decimal quantities.']]);
                }
            }

            if ($clientUuid) {
                $existing = InventoryMovement::query()->where('client_uuid', $clientUuid)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $balance = InventoryBalance::query()
                ->where('stock_location_id', $locationId)
                ->where('variant_id', $variantId)
                ->lockForUpdate()
                ->first();

            if (! $balance) {
                $balance = new InventoryBalance([
                    'stock_location_id' => $locationId,
                    'variant_id' => $variantId,
                    'quantity' => 0,
                    'average_cost' => 0,
                ]);
                $balance->save();
                // re-lock freshly created row
                $balance = InventoryBalance::query()
                    ->where('stock_location_id', $locationId)
                    ->where('variant_id', $variantId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $currentQty = (float) $balance->quantity;
            $delta = (float) $qty;
            $newQty = $currentQty + $delta;

            if ($newQty < -0.0005) {
                throw ValidationException::withMessages([
                    'quantity' => ['Insufficient stock: movement would result in negative balance.'],
                ]);
            }

            // F-009: when an outgoing movement explicitly specifies a batch, enforce batch availability.
            // Batch-less outgoing movements remain supported for legacy/manual flows (BD-002 proposed).
            if ($delta < 0 && $batchNo !== null && $batchNo !== '') {
                $batchQty = (float) InventoryMovement::query()
                    ->where('stock_location_id', $locationId)
                    ->where('variant_id', $variantId)
                    ->where('batch_no', $batchNo)
                    ->when($expiryDate !== null && $expiryDate !== '', fn ($q) => $q->whereDate('expiry_date', $expiryDate))
                    ->lockForUpdate()
                    ->get(['quantity'])
                    ->sum('quantity');
                $newBatchQty = $batchQty + $delta;
                if ($newBatchQty < -0.0005) {
                    throw ValidationException::withMessages([
                        'batch_no' => ["Insufficient stock for batch {$batchNo}: available ".round($batchQty, 3).", requested ".round(abs($delta), 3)."."],
                    ]);
                }
            }

            // BD-001 Proposed: moving weighted average on inbound positive movements with cost.
            $newAvgCost = (float) $balance->average_cost;
            if ($delta > 0 && (float) $unitCost > 0) {
                $oldValue = $currentQty * $newAvgCost;
                $inValue = $delta * (float) $unitCost;
                $denom = $currentQty + $delta;
                $newAvgCost = $denom > 0 ? ($oldValue + $inValue) / $denom : (float) $unitCost;
            }

            $balance->quantity = round($newQty, 3);
            $balance->average_cost = round($newAvgCost, 2);
            $balance->updated_at = now();
            $balance->save();

            $movement = InventoryMovement::query()->create([
                'stock_location_id' => $locationId,
                'variant_id' => $variantId,
                'quantity' => round($delta, 3),
                'unit_cost' => round((float) $unitCost, 2),
                'movement_type' => $data['movement_type'],
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'batch_no' => $batchNo,
                'expiry_date' => $expiryDate,
                'occurred_at' => $data['occurred_at'] ?? now(),
                'created_by' => $data['created_by'] ?? null,
                'reason' => $data['reason'] ?? null,
                'client_uuid' => $clientUuid,
                'created_at' => now(),
            ]);

            return $movement;
        });
    }

    public function getBalance(int $locationId, int $variantId): ?InventoryBalance
    {
        return InventoryBalance::query()
            ->where('stock_location_id', $locationId)
            ->where('variant_id', $variantId)
            ->first();
    }

    public function ensureLocationExists(int $locationId): StockLocation
    {
        return StockLocation::query()->findOrFail($locationId);
    }
}
