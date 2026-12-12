<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentMethodRequest;
use App\Http\Requests\UpdatePaymentMethodRequest;
use App\Http\Resources\PaymentMethodResource;
use App\Models\PaymentMethod;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PaymentMethodController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('settings.view');
        $search = trim((string) $request->query('search', ''));

        $methods = PaymentMethod::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"))
            ->orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'data' => PaymentMethodResource::collection($methods),
        ]);
    }

    public function store(StorePaymentMethodRequest $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $method = PaymentMethod::query()->create([
            'name' => $request->string('name'),
            'slug' => $this->uniqueSlug($request->string('name')->value()),
            'sort_order' => $request->integer('sort_order', 0),
            'is_active' => $request->boolean('is_active', true),
            'created_by' => $request->user()->id,
        ]);

        AuditLogger::log('payment_method.created', $method, null, $method->toArray());

        return (new PaymentMethodResource($method))->response()->setStatusCode(201);
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $paymentMethod): PaymentMethodResource
    {
        Gate::authorize('settings.manage');

        $old = $paymentMethod->toArray();
        $data = $request->safe()->only(['name', 'sort_order', 'is_active']);

        if (array_key_exists('name', $data) && $data['name'] !== $paymentMethod->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $paymentMethod->id);
        }

        $paymentMethod->update($data);

        AuditLogger::log('payment_method.updated', $paymentMethod, $old, $paymentMethod->fresh()->toArray());

        return new PaymentMethodResource($paymentMethod);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'method';
        $slug = $base;
        $suffix = 2;

        while (PaymentMethod::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
