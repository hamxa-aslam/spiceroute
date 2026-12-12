<?php

namespace App\Http\Middleware;

use App\Support\IdempotencyService;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotency
{
    public function __construct(private readonly IdempotencyService $idempotency) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || trim($key) === '') {
            return $next($request);
        }

        $key = trim($key);
        $userId = $request->user()?->id;
        $endpoint = $request->path();
        $hash = $this->idempotency->hashRequest($request);

        $existing = $this->idempotency->find($key, $userId, $endpoint);
        if ($existing) {
            if ($existing->request_hash !== $hash) {
                return response()->json([
                    'message' => 'Idempotency key reused with a different payload.',
                    'errors' => ['Idempotency-Key' => ['Key was already used with a different request payload.']],
                ], 409);
            }

            return $this->idempotency->replay($existing);
        }

        $response = $next($request);

        if ($response instanceof JsonResponse) {
            try {
                $this->idempotency->store($request, $response, $key);
            } catch (QueryException $e) {
                $record = $this->idempotency->find($key, $userId, $endpoint);
                if ($record) {
                    if ($record->request_hash !== $hash) {
                        return response()->json([
                            'message' => 'Idempotency key reused with a different payload.',
                            'errors' => ['Idempotency-Key' => ['Key was already used with a different request payload.']],
                        ], 409);
                    }

                    return $this->idempotency->replay($record);
                }
            }
        }

        return $response;
    }
}
