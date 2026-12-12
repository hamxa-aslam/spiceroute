<?php

namespace App\Support;

use App\Models\Commission;
use App\Models\CustomProductRequest;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockAdjustment;
use App\Models\SyncConflict;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Builds the operational alert inbox required by PRD §17.
 *
 * Every alert has a stable `key` (independent of message text) so read/unread
 * state survives value changes and duplicate alerts are collapsed. Alerts are
 * filtered by the recipient's permissions so users only receive the alerts
 * relevant to their role.
 */
class NotificationService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        $notifications = [];

        if ($user->hasPermission('inventory.view')) {
            $this->append($notifications, $this->lowStock());
            $this->append($notifications, $this->expiringStock());
            $this->append($notifications, $this->stockDiscrepancies());
        }

        if ($user->hasPermission('mobile.custom_requests.review') || $user->hasPermission('sales.view')) {
            $this->append($notifications, $this->pendingCustomRequests());
        }

        if ($user->hasPermission('mobile.access') || $user->hasPermission('sales.view')) {
            $this->append($notifications, $this->failedSync());
        }

        if ($user->hasPermission('trips.settle') || $user->hasPermission('trips.create')) {
            $this->append($notifications, $this->tripsReturnedNotSettled());
        }

        if ($user->hasPermission('payments.verify') || $user->hasPermission('payments.view')) {
            $this->append($notifications, $this->pendingPaymentVerification());
        }

        if ($user->hasPermission('reports.view')) {
            $this->append($notifications, $this->commissionsReady());
        }

        if ($user->hasPermission('finance.view') || $user->hasPermission('reports.view') || $user->hasPermission('sales.view')) {
            [$outstanding, $breaches] = $this->customerBalances();
            $this->append($notifications, $outstanding);
            $this->append($notifications, $breaches);
        }

        // De-duplicate by stable key (defensive; keys are already unique).
        $deduped = [];
        foreach ($notifications as $notification) {
            $deduped[$notification['key']] = $notification;
        }

        $severityRank = ['danger' => 0, 'warning' => 1, 'info' => 2, 'success' => 3];
        $rows = array_values($deduped);
        usort($rows, function (array $a, array $b) use ($severityRank): int {
            $rank = ($severityRank[$a['severity']] ?? 9) <=> ($severityRank[$b['severity']] ?? 9);

            return $rank !== 0 ? $rank : strcmp((string) $b['occurred_at'], (string) $a['occurred_at']);
        });

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $target
     * @param  array<int, array<string, mixed>>  $items
     */
    private function append(array &$target, array $items): void
    {
        foreach ($items as $item) {
            $target[] = $item;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lowStock(): array
    {
        return InventoryBalance::query()
            ->select('inventory_balances.*')
            ->join('product_variants', 'product_variants.id', '=', 'inventory_balances.variant_id')
            ->with(['stockLocation:id,name', 'variant:id,product_id,name,sku,reorder_level,stock_unit_id', 'variant.product:id,name', 'variant.stockUnit:id,name,symbol'])
            ->whereNotNull('product_variants.reorder_level')
            ->whereColumn('inventory_balances.quantity', '<=', 'product_variants.reorder_level')
            ->limit(50)
            ->get()
            ->map(function (InventoryBalance $balance): array {
                $qty = round((float) $balance->quantity, 3);
                $level = round((float) $balance->variant?->reorder_level, 3);
                $out = $qty <= 0;

                return $this->make(
                    key: 'low_stock:inventory_balance:'.$balance->id,
                    type: $out ? 'out_of_stock' : 'low_stock',
                    severity: $out ? 'danger' : 'warning',
                    title: $out ? 'Out of stock' : 'Low stock',
                    message: sprintf(
                        '%s (%s) at %s has %s %s, at or below the reorder level of %s.',
                        $balance->variant?->product?->name ?? 'Product',
                        $balance->variant?->name ?? 'Variant',
                        $balance->stockLocation?->name ?? 'Location',
                        $qty,
                        $balance->variant?->stockUnit?->symbol ?? '',
                        $level,
                    ),
                    entityType: 'inventory_balance',
                    entityId: $balance->id,
                    occurredAt: $balance->updated_at,
                );
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function expiringStock(): array
    {
        $today = now()->startOfDay();
        $cutoff = now()->addDays(30)->toDateString();

        $rows = InventoryMovement::query()
            ->select([
                'stock_location_id',
                'variant_id',
                'batch_no',
                'expiry_date',
                DB::raw('SUM(quantity) as quantity'),
            ])
            ->with(['stockLocation:id,name', 'variant:id,product_id,name', 'variant.product:id,name'])
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $cutoff)
            ->groupBy('stock_location_id', 'variant_id', 'batch_no', 'expiry_date')
            ->havingRaw('SUM(quantity) > 0')
            ->orderBy('expiry_date')
            ->limit(50)
            ->get();

        $notifications = [];
        foreach ($rows as $row) {
            $expiry = Carbon::parse($row->expiry_date)->startOfDay();
            $expired = $expiry->lt($today);
            $key = sprintf('batch_expiry:%s:%s:%s:%s', $row->stock_location_id, $row->variant_id, $row->batch_no ?? '-', $expiry->toDateString());

            $notifications[] = $this->make(
                key: $key,
                type: $expired ? 'expired_inventory' : 'near_expiry_inventory',
                severity: $expired ? 'danger' : 'warning',
                title: $expired ? 'Expired inventory' : 'Near-expiry inventory',
                message: sprintf(
                    '%s (%s) batch %s at %s expires %s with %s on hand.',
                    $row->variant?->product?->name ?? 'Product',
                    $row->variant?->name ?? 'Variant',
                    $row->batch_no ?? '—',
                    $row->stockLocation?->name ?? 'Location',
                    $expiry->toDateString(),
                    round((float) $row->quantity, 3),
                ),
                entityType: 'inventory_batch',
                entityId: $row->variant_id,
                occurredAt: $row->expiry_date,
            );
        }

        return $notifications;
    }

    /**
     * Confirmed stock adjustments represent recorded inventory discrepancies.
     *
     * @return array<int, array<string, mixed>>
     */
    private function stockDiscrepancies(): array
    {
        return StockAdjustment::query()
            ->with(['location:id,name'])
            ->withSum('items as adjusted_quantity', 'quantity')
            ->where('status', 'confirmed')
            ->where('adjusted_at', '>=', now()->subDays(30))
            ->latest('adjusted_at')
            ->limit(30)
            ->get()
            ->filter(fn (StockAdjustment $adjustment) => abs((float) ($adjustment->adjusted_quantity ?? 0)) > 0)
            ->map(fn (StockAdjustment $adjustment): array => $this->make(
                key: 'inventory_discrepancy:stock_adjustment:'.$adjustment->id,
                type: 'inventory_discrepancy',
                severity: 'warning',
                title: 'Inventory discrepancy recorded',
                message: sprintf(
                    'Adjustment %s at %s changed inventory by %s. Reason: %s',
                    $adjustment->reference_no,
                    $adjustment->location?->name ?? 'Location',
                    round((float) $adjustment->adjusted_quantity, 3),
                    $adjustment->reason,
                ),
                entityType: 'stock_adjustment',
                entityId: $adjustment->id,
                occurredAt: $adjustment->adjusted_at,
            ))
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pendingCustomRequests(): array
    {
        return CustomProductRequest::query()
            ->with('customer:id,name')
            ->where('status', 'pending')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (CustomProductRequest $request): array => $this->make(
                key: 'custom_request:pending:'.$request->id,
                type: 'custom_order_request',
                severity: 'info',
                title: 'New custom order request',
                message: sprintf(
                    'Request %s from %s needs review.',
                    $request->request_no,
                    $request->customer?->name ?? $request->requester_name ?? 'customer',
                ),
                entityType: 'custom_product_request',
                entityId: $request->id,
                occurredAt: $request->created_at,
            ))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function failedSync(): array
    {
        return SyncConflict::query()
            ->with('device:id,device_id')
            ->where('status', 'unresolved')
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (SyncConflict $conflict): array => $this->make(
                key: 'failed_sync:sync_conflict:'.$conflict->id,
                type: 'failed_sync',
                severity: 'warning',
                title: 'Failed mobile synchronization',
                message: sprintf(
                    'Device %s has an unresolved sync conflict for %s.',
                    $conflict->device?->device_id ?? 'unknown',
                    $conflict->entity_type ?? 'record',
                ),
                entityType: 'sync_conflict',
                entityId: $conflict->id,
                occurredAt: $conflict->created_at,
            ))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tripsReturnedNotSettled(): array
    {
        return Trip::query()
            ->with(['vehicle:id,name'])
            ->where('status', 'returned')
            ->whereDoesntHave('settlement', fn ($q) => $q->where('status', 'approved'))
            ->latest('returned_at')
            ->limit(50)
            ->get()
            ->map(fn (Trip $trip): array => $this->make(
                key: 'trip_unsettled:trip:'.$trip->id,
                type: 'trip_not_settled',
                severity: 'warning',
                title: 'Trip returned but not settled',
                message: sprintf('Trip %s returned %s and is awaiting settlement.', $trip->trip_no, $trip->returned_at?->toDateString() ?? '—'),
                entityType: 'trip',
                entityId: $trip->id,
                occurredAt: $trip->returned_at,
            ))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pendingPaymentVerification(): array
    {
        return Payment::query()
            ->with('customer:id,name')
            ->where('status', 'pending')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (Payment $payment): array => $this->make(
                key: 'pending_payment:payment:'.$payment->id,
                type: 'pending_payment_verification',
                severity: 'info',
                title: 'Pending payment verification',
                message: sprintf(
                    'Payment %s of %s from %s awaits verification.',
                    $payment->payment_no,
                    number_format((float) $payment->amount, 2),
                    $payment->customer?->name ?? 'customer',
                ),
                entityType: 'payment',
                entityId: $payment->id,
                occurredAt: $payment->created_at,
            ))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function commissionsReady(): array
    {
        return Commission::query()
            ->with(['employee:id,name', 'invoice:id,invoice_no'])
            ->where('status', 'earned')
            ->where('commission_amount', '>', 0)
            ->latest('earned_at')
            ->limit(50)
            ->get()
            ->map(fn (Commission $commission): array => $this->make(
                key: 'commission_ready:commission:'.$commission->id,
                type: 'commission_ready',
                severity: 'success',
                title: 'Commission ready for approval/payment',
                message: sprintf(
                    '%s earned %s commission on invoice %s.',
                    $commission->employee?->name ?? 'Employee',
                    number_format((float) $commission->commission_amount, 2),
                    $commission->invoice?->invoice_no ?? '—',
                ),
                entityType: 'commission',
                entityId: $commission->id,
                occurredAt: $commission->earned_at,
            ))
            ->all();
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function customerBalances(): array
    {
        $customers = Customer::query()->where('is_active', true)->get();
        $outstanding = [];
        $breaches = [];

        foreach ($customers as $customer) {
            $invoiced = (float) SalesInvoice::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('total');
            $returns = (float) SalesReturn::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('total');
            $payments = (float) Payment::query()->where('customer_id', $customer->id)->where('status', 'confirmed')->sum('amount');
            $balance = round((float) $customer->opening_balance + $invoiced - $returns - $payments, 2);

            if ($balance <= 0) {
                continue;
            }

            $outstanding[] = $this->make(
                key: 'customer_outstanding:customer:'.$customer->id,
                type: 'outstanding_balance',
                severity: 'warning',
                title: 'Outstanding customer balance',
                message: sprintf('%s owes %s.', $customer->name, number_format($balance, 2)),
                entityType: 'customer',
                entityId: $customer->id,
                occurredAt: now(),
            );

            $limit = (float) $customer->credit_limit;
            if ($limit > 0 && $balance > $limit) {
                $breaches[] = $this->make(
                    key: 'credit_limit_breach:customer:'.$customer->id,
                    type: 'credit_limit_breach',
                    severity: 'danger',
                    title: 'Customer credit-limit breach',
                    message: sprintf('%s owes %s against a credit limit of %s.', $customer->name, number_format($balance, 2), number_format($limit, 2)),
                    entityType: 'customer',
                    entityId: $customer->id,
                    occurredAt: now(),
                );
            }
        }

        return [$outstanding, $breaches];
    }

    /**
     * @return array<string, mixed>
     */
    private function make(
        string $key,
        string $type,
        string $severity,
        string $title,
        string $message,
        string $entityType,
        int|string $entityId,
        mixed $occurredAt = null,
    ): array {
        return [
            'key' => $key,
            'type' => $type,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'occurred_at' => $occurredAt instanceof \DateTimeInterface ? $occurredAt->format(DATE_ATOM) : (string) ($occurredAt ?? now()->toIso8601String()),
        ];
    }
}
