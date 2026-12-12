<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockLocation;
use App\Support\AccountingPostingService;
use App\Support\AuditLogger;
use App\Support\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function __construct(private readonly InventoryService $inventory, private readonly AccountingPostingService $posting) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchases.view');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        $purchases = Purchase::query()
            ->with(['supplier', 'warehouse', 'items.variant.product'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('supplier_invoice_no', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            })
            ->latest('id')
            ->paginate($perPage);

        return response()->json($purchases);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchases.receive');

        $validated = $this->validatePurchase($request);

        $purchase = DB::transaction(function () use ($validated, $request) {
            $purchase = Purchase::query()->create([
                'supplier_id' => $validated['supplier_id'],
                'warehouse_id' => $validated['warehouse_id'],
                'reference_no' => $validated['reference_no'] ?? $this->generateReference(),
                'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? null,
                'purchase_date' => $validated['purchase_date'],
                'payment_status' => 'unpaid',
                'subtotal' => 0,
                'discount' => $validated['discount'] ?? 0,
                'total' => 0,
                'paid_amount' => 0,
                'notes' => $validated['notes'] ?? null,
                'attachment_path' => $validated['attachment_path'] ?? null,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            $subtotal = $this->syncItems($purchase, $validated['items']);
            $total = max(0, $subtotal - (float) $purchase->discount);
            $purchase->update(['subtotal' => $subtotal, 'total' => $total]);

            AuditLogger::log('purchase.created', $purchase, null, $purchase->load('items')->toArray());

            return $purchase;
        });

        return response()->json($purchase->load(['supplier', 'warehouse', 'items.variant.product']), 201);
    }

    public function confirm(Request $request, Purchase $purchase): JsonResponse
    {
        Gate::authorize('purchases.receive');

        if ($purchase->status === 'confirmed') {
            return response()->json($purchase->load(['supplier', 'warehouse', 'items.variant.product']));
        }

        if ($purchase->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Only draft purchases can be confirmed.']]);
        }

        $validated = $request->validate([
            'stock_location_id' => ['required', 'integer', 'exists:stock_locations,id'],
        ]);

        $location = StockLocation::query()->findOrFail($validated['stock_location_id']);
        if ((int) $location->warehouse_id !== (int) $purchase->warehouse_id) {
            throw ValidationException::withMessages(['stock_location_id' => ['Stock location must belong to the purchase warehouse.']]);
        }

        $purchase = DB::transaction(function () use ($purchase, $location, $request) {
            $purchase->refresh();
            if ($purchase->status === 'confirmed') {
                return $purchase;
            }

            foreach ($purchase->items as $item) {
                $this->inventory->recordMovement([
                    'stock_location_id' => $location->id,
                    'variant_id' => $item->variant_id,
                    'quantity' => (float) $item->quantity,
                    'unit_cost' => (string) $item->unit_cost,
                    'movement_type' => 'purchase_receipt',
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'batch_no' => $item->batch_no,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                    'occurred_at' => now(),
                    'created_by' => $request->user()->id,
                    'reason' => 'Purchase receipt confirmed',
                ]);
            }

            $old = $purchase->toArray();
            $purchase->update(['status' => 'confirmed']);
            AuditLogger::log('purchase.confirmed', $purchase, $old, $purchase->fresh()->toArray());

            return $purchase;
        });

        $this->posting->postPurchaseConfirmed($purchase, $request->user()->id);

        return response()->json($purchase->load(['supplier', 'warehouse', 'items.variant.product']));
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePurchase(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'reference_no' => ['nullable', 'string', 'max:64', 'unique:purchases,reference_no'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:64'],
            'purchase_date' => ['required', 'date'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'attachment_path' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.batch_no' => ['nullable', 'string', 'max:64'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);
    }

    public function uploadAttachment(Request $request): JsonResponse
    {
        Gate::authorize('purchases.receive');
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf,webp'],
        ]);
        $path = $request->file('file')->store('purchase-attachments', 'public');

        return response()->json(['data' => ['path' => $path, 'url' => Storage::disk('public')->url($path)]], 201);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(Purchase $purchase, array $items): float
    {
        $subtotal = 0.0;
        foreach ($items as $item) {
            $qty = (float) $item['quantity'];
            $cost = (float) $item['unit_cost'];
            $lineTotal = round($qty * $cost, 2);
            $subtotal += $lineTotal;

            PurchaseItem::query()->create([
                'purchase_id' => $purchase->id,
                'variant_id' => $item['variant_id'],
                'batch_no' => $item['batch_no'] ?? null,
                'expiry_date' => $item['expiry_date'] ?? null,
                'quantity' => $qty,
                'unit_cost' => $cost,
                'line_total' => $lineTotal,
            ]);
        }

        return round($subtotal, 2);
    }

    private function generateReference(): string
    {
        return app(\App\Support\DocumentSequenceService::class)->next('purchase','PUR');
    }
}
