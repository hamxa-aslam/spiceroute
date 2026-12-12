<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerProductPrice;
use App\Models\CustomerProductPriceHistory;
use App\Models\ProductVariant;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerPriceController extends Controller
{
    public function index(Customer $customer): JsonResponse
    {
        Gate::authorize('customers.view');
        $prices = CustomerProductPrice::query()
            ->where('customer_id', $customer->id)
            ->with(['variant.product:id,name,sku', 'variant.latestPrice'])
            ->orderByDesc('id')->get();

        return response()->json(['data' => $prices]);
    }

    public function store(Request $request, Customer $customer): JsonResponse
    {
        Gate::authorize('customers.update');
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'price' => ['required', 'numeric', 'min:0'],
            'effective_from' => ['nullable', 'date'],
        ]);
        $existing = CustomerProductPrice::query()->where('customer_id', $customer->id)->where('variant_id', $data['variant_id'])->first();
        $price = CustomerProductPrice::query()->updateOrCreate(
            ['customer_id' => $customer->id, 'variant_id' => $data['variant_id']],
            ['price' => $data['price'], 'effective_from' => $data['effective_from'] ?? null, 'created_by' => $request->user()->id]
        );
        CustomerProductPriceHistory::query()->create([
            'customer_id' => $customer->id,
            'variant_id' => $data['variant_id'],
            'price' => $data['price'],
            'effective_from' => $data['effective_from'] ?? null,
            'created_by' => $request->user()->id,
        ]);
        AuditLogger::log('customer_price.upserted', $price, $existing?->toArray(), $price->toArray());

        return response()->json(['data' => $price->load('variant.product')], 201);
    }

    public function destroy(Customer $customer, CustomerProductPrice $price): JsonResponse
    {
        Gate::authorize('customers.update');
        abort_unless($price->customer_id === $customer->id, 404);
        $old = $price->toArray();
        $price->delete();
        AuditLogger::log('customer_price.deleted', $price, $old, null);

        return response()->json(['message' => 'Deleted']);
    }

    public function history(Customer $customer): JsonResponse
    {
        Gate::authorize('customers.view');
        $rows = CustomerProductPriceHistory::query()
            ->where('customer_id', $customer->id)
            ->with(['variant.product:id,name,sku'])
            ->orderByDesc('id')->limit(200)->get();
        return response()->json(['data' => $rows]);
    }

    public function resolve(Request $request): JsonResponse
    {
        Gate::authorize('sales.view');
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
        ]);
        $customerPrice = CustomerProductPrice::query()
            ->where('customer_id', $data['customer_id'])
            ->where('variant_id', $data['variant_id'])
            ->first();
        $variant = ProductVariant::query()->with('latestPrice')->findOrFail($data['variant_id']);
        $base = $variant->latestPrice;

        return response()->json(['data' => [
            'customer_id' => (int) $data['customer_id'],
            'variant_id' => (int) $data['variant_id'],
            'resolved_price' => $customerPrice ? (float) $customerPrice->price : (float) ($base?->standard_selling_price ?? 0),
            'source' => $customerPrice ? 'customer_price' : 'standard_price',
            'standard_selling_price' => (float) ($base?->standard_selling_price ?? 0),
            'minimum_selling_price' => (float) ($base?->minimum_selling_price ?? 0),
            'cost_price' => (float) ($base?->cost_price ?? 0),
        ]]);
    }
}
