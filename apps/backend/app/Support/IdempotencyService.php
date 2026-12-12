<?php

namespace App\Support;

use App\Models\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IdempotencyService
{
    public function hashRequest(Request $request): string
    {
        $payload = [
            'method' => $request->method(),
            'path' => $request->path(),
            'body' => $request->all(),
        ];

        return hash('sha256', json_encode($payload));
    }

    public function find(string $key, ?int $userId, string $endpoint): ?IdempotencyKey
    {
        return IdempotencyKey::query()
            ->where('key', $key)
            ->where('user_id', $userId)
            ->where('endpoint', $endpoint)
            ->first();
    }

    public function store(Request $request, JsonResponse $response, string $key): void
    {
        $status = $response->getStatusCode();
        if ($status >= 500) {
            return;
        }

        $body = json_decode($response->getContent(), true);

        IdempotencyKey::query()->create([
            'key' => $key,
            'user_id' => $request->user()?->id,
            'endpoint' => $request->path(),
            'request_hash' => $this->hashRequest($request),
            'response_status' => $status,
            'response_body' => is_array($body) ? $body : ['raw' => $response->getContent()],
            'created_at' => now(),
        ]);
    }

    public function replay(IdempotencyKey $record): JsonResponse
    {
        return response()->json($record->response_body, $record->response_status ?? 200)
            ->header('X-Idempotency-Replayed', 'true');
    }
}
