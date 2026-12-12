<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('products.view');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $products = Product::query()
            ->with(['category', 'baseUnit', 'variants.stockUnit', 'variants.latestPrice', 'images'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhereHas('variants', fn ($v) => $v->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate($perPage);

        return response()->json($products);
    }

    public function show(Product $product): JsonResponse
    {
        Gate::authorize('products.view');
        $product->load(['category', 'baseUnit', 'variants.stockUnit', 'variants.latestPrice', 'variants.prices', 'images']);

        return response()->json(['data' => $product]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('products.create');
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'base_unit_id' => ['required', 'integer', 'exists:units,id'],
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:64', 'unique:products,sku'],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'track_batch' => ['sometimes', 'boolean'],
            'track_expiry' => ['sometimes', 'boolean'],
            'shelf_life_days' => ['nullable', 'integer', 'min:0'],
            'variants' => ['sometimes', 'array', 'min:1'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:255'],
            'variants.*.sku' => ['required_with:variants', 'string', 'max:64', 'distinct', 'unique:product_variants,sku'],
            'variants.*.pack_size' => ['sometimes', 'numeric', 'gt:0'],
            'variants.*.reorder_level' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'variants.*.stock_unit_id' => ['required_with:variants', 'integer', 'exists:units,id'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
            'variants.*.cost_price' => ['sometimes', 'numeric', 'min:0'],
            'variants.*.minimum_selling_price' => ['sometimes', 'numeric', 'min:0'],
            'variants.*.standard_selling_price' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $product = DB::transaction(function () use ($data, $request) {
            $variants = $data['variants'] ?? [];
            unset($data['variants']);
            $product = Product::query()->create($data);

            foreach ($variants as $variantData) {
                $variant = ProductVariant::query()->create([
                    'product_id' => $product->id,
                    'name' => $variantData['name'],
                    'sku' => $variantData['sku'],
                    'pack_size' => $variantData['pack_size'] ?? 1,
                    'reorder_level' => $variantData['reorder_level'] ?? null,
                    'stock_unit_id' => $variantData['stock_unit_id'],
                    'is_active' => $variantData['is_active'] ?? true,
                ]);

                ProductPrice::query()->create([
                    'variant_id' => $variant->id,
                    'cost_price' => $variantData['cost_price'] ?? 0,
                    'minimum_selling_price' => $variantData['minimum_selling_price'] ?? 0,
                    'standard_selling_price' => $variantData['standard_selling_price'] ?? 0,
                    'effective_from' => now(),
                    'created_by' => $request->user()->id,
                ]);
            }

            AuditLogger::log('product.created', $product, null, $product->load('variants.prices')->toArray());

            return $product;
        });

        return response()->json(['data' => $product->load(['category', 'baseUnit', 'variants.stockUnit', 'variants.latestPrice'])], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('products.update');
        $old = $product->toArray();
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'base_unit_id' => ['sometimes', 'integer', 'exists:units,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'sku' => ['sometimes', 'string', 'max:64', 'unique:products,sku,'.$product->id],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'track_batch' => ['sometimes', 'boolean'],
            'track_expiry' => ['sometimes', 'boolean'],
            'shelf_life_days' => ['nullable', 'integer', 'min:0'],
        ]);
        $product->update($data);
        AuditLogger::log('product.updated', $product, $old, $product->fresh()->toArray());

        return response()->json(['data' => $product->load(['category', 'baseUnit', 'variants.stockUnit', 'variants.latestPrice', 'images'])]);
    }

    public function uploadImage(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('products.update');
        $data = $request->validate([
            'image' => ['required', 'file', 'image', 'max:5120'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        $path = $request->file('image')->store('product-images', 'public');
        $isPrimary = (bool) ($data['is_primary'] ?? false);
        if ($isPrimary) {
            $product->images()->update(['is_primary' => false]);
        }
        $image = $product->images()->create([
            'path' => $path,
            'alt_text' => $data['alt_text'] ?? null,
            'sort_order' => $data['sort_order'] ?? ((int) $product->images()->max('sort_order') + 1),
            'is_primary' => $isPrimary || ! $product->images()->where('is_primary', true)->exists(),
        ]);
        AuditLogger::log('product.image_uploaded', $product, null, $image->toArray());

        return response()->json(['data' => $image], 201);
    }

    public function updateImage(Request $request, Product $product, ProductImage $image): JsonResponse
    {
        Gate::authorize('products.update');
        abort_unless($image->product_id === $product->id, 404);
        $old = $image->toArray();
        $data = $request->validate([
            'alt_text' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);
        if (($data['is_primary'] ?? false) === true) {
            $product->images()->where('id', '!=', $image->id)->update(['is_primary' => false]);
        }
        $image->update($data);
        AuditLogger::log('product.image_updated', $product, $old, $image->fresh()->toArray());

        return response()->json(['data' => $image->fresh()]);
    }

    public function deleteImage(Product $product, ProductImage $image): JsonResponse
    {
        Gate::authorize('products.update');
        abort_unless($image->product_id === $product->id, 404);
        $old = $image->toArray();
        Storage::disk('public')->delete($image->path);
        $wasPrimary = $image->is_primary;
        $image->delete();
        if ($wasPrimary) {
            $next = $product->images()->orderBy('sort_order')->first();
            if ($next) {
                $next->update(['is_primary' => true]);
            }
        }
        AuditLogger::log('product.image_deleted', $product, $old, null);

        return response()->json(['message' => 'Deleted']);
    }

    public function variants(Request $request): JsonResponse
    {
        Gate::authorize('products.view');
        $search = trim((string) $request->query('search', ''));
        $perPage = min(50, max(1, (int) $request->query('per_page', 20)));
        $variants = ProductVariant::query()
            ->with(['product:id,name,sku', 'stockUnit:id,name,symbol', 'latestPrice'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            })
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json($variants);
    }

    public function storeVariant(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('products.update');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:64', 'unique:product_variants,sku'],
            'pack_size' => ['sometimes', 'numeric', 'gt:0'],
            'reorder_level' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'stock_unit_id' => ['required', 'integer', 'exists:units,id'],
            'is_active' => ['sometimes', 'boolean'],
            'cost_price' => ['sometimes', 'numeric', 'min:0'],
            'minimum_selling_price' => ['sometimes', 'numeric', 'min:0'],
            'standard_selling_price' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $variant = DB::transaction(function () use ($product, $data, $request) {
            $variant = ProductVariant::query()->create([
                'product_id' => $product->id,
                'name' => $data['name'],
                'sku' => $data['sku'],
                'pack_size' => $data['pack_size'] ?? 1,
                'reorder_level' => $data['reorder_level'] ?? null,
                'stock_unit_id' => $data['stock_unit_id'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            ProductPrice::query()->create([
                'variant_id' => $variant->id,
                'cost_price' => $data['cost_price'] ?? 0,
                'minimum_selling_price' => $data['minimum_selling_price'] ?? 0,
                'standard_selling_price' => $data['standard_selling_price'] ?? 0,
                'effective_from' => now(),
                'created_by' => $request->user()->id,
            ]);

            AuditLogger::log('product.variant_created', $product, null, $variant->load('latestPrice')->toArray());

            return $variant;
        });

        return response()->json(['data' => $variant->load(['stockUnit', 'latestPrice'])], 201);
    }

    public function updateVariant(Request $request, Product $product, ProductVariant $variant): JsonResponse
    {
        Gate::authorize('products.update');
        abort_unless($variant->product_id === $product->id, 404);
        $old = $variant->load('latestPrice')->toArray();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'sku' => ['sometimes', 'string', 'max:64', 'unique:product_variants,sku,'.$variant->id],
            'pack_size' => ['sometimes', 'numeric', 'gt:0'],
            'reorder_level' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'stock_unit_id' => ['sometimes', 'integer', 'exists:units,id'],
            'is_active' => ['sometimes', 'boolean'],
            'cost_price' => ['sometimes', 'numeric', 'min:0'],
            'minimum_selling_price' => ['sometimes', 'numeric', 'min:0'],
            'standard_selling_price' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $variant = DB::transaction(function () use ($variant, $data, $request, $product, $old) {
            $variantFields = collect($data)->only(['name', 'sku', 'pack_size', 'reorder_level', 'stock_unit_id', 'is_active'])->all();
            if ($variantFields !== []) {
                $variant->update($variantFields);
            }

            $priceFields = collect($data)->only(['cost_price', 'minimum_selling_price', 'standard_selling_price']);
            if ($priceFields->isNotEmpty()) {
                $latest = $variant->latestPrice;
                ProductPrice::query()->create([
                    'variant_id' => $variant->id,
                    'cost_price' => $priceFields->has('cost_price') ? $priceFields['cost_price'] : ($latest?->cost_price ?? 0),
                    'minimum_selling_price' => $priceFields->has('minimum_selling_price') ? $priceFields['minimum_selling_price'] : ($latest?->minimum_selling_price ?? 0),
                    'standard_selling_price' => $priceFields->has('standard_selling_price') ? $priceFields['standard_selling_price'] : ($latest?->standard_selling_price ?? 0),
                    'effective_from' => now(),
                    'created_by' => $request->user()->id,
                ]);
            }

            AuditLogger::log('product.variant_updated', $product, $old, $variant->fresh()->load('latestPrice')->toArray());

            return $variant;
        });

        return response()->json(['data' => $variant->fresh()->load(['stockUnit', 'latestPrice'])]);
    }

    public function destroyVariant(Product $product, ProductVariant $variant): JsonResponse
    {
        Gate::authorize('products.update');
        abort_unless($variant->product_id === $product->id, 404);

        if ($variant->prices()->exists() || \App\Models\InventoryBalance::query()->where('variant_id', $variant->id)->exists() || \App\Models\InventoryMovement::query()->where('variant_id', $variant->id)->exists()) {
            return response()->json(['message' => 'Variant cannot be deleted because it has pricing or inventory history. Deactivate it instead.'], 422);
        }

        $old = $variant->toArray();
        $variant->delete();
        AuditLogger::log('product.variant_deleted', $product, $old, null);

        return response()->json(['message' => 'Deleted']);
    }
}
