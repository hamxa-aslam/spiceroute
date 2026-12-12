<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('products.view');
        $search = trim((string) $request->query('search', ''));
        $categories = Category::query()
            ->with('parent')
            ->withCount('products')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"))
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        return response()->json(['data' => $categories]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('products.create');
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:categories,slug'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        $data['slug'] = $data['slug'] ?? $this->uniqueSlug($data['name']);
        $category = Category::query()->create($data);
        AuditLogger::log('category.created', $category, null, $category->toArray());

        return response()->json(['data' => $category->load('parent')], 201);
    }

    public function show(Category $category): JsonResponse
    {
        Gate::authorize('products.view');

        return response()->json(['data' => $category->load('parent')->loadCount('products')]);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        Gate::authorize('products.update');
        $old = $category->toArray();
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', 'unique:categories,slug,'.$category->id],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        if (isset($data['parent_id']) && (int) $data['parent_id'] === $category->id) {
            return response()->json(['message' => 'Category cannot be its own parent.'], 422);
        }
        if (isset($data['name']) && ! isset($data['slug'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $category->id);
        }
        $category->update($data);
        AuditLogger::log('category.updated', $category, $old, $category->fresh()->toArray());

        return response()->json(['data' => $category->fresh()->load('parent')]);
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('products.update');
        if ($category->products()->exists()) {
            return response()->json(['message' => 'Cannot delete category with products. Reassign products first.'], 422);
        }
        $category->children()->update(['parent_id' => null]);
        $old = $category->toArray();
        $category->delete();
        AuditLogger::log('category.deleted', $category, $old, null);

        return response()->json(['message' => 'Deleted']);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $suffix = 2;
        while (Category::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
