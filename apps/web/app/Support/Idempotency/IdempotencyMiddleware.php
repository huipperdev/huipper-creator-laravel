<?php

namespace App\Support\Idempotency;

use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * PRD Section 28: Scoped Idempotency-Key enforcement for financial and retried mutations.
 * Retains outcomes for >= 7 days and rejects key reuse with a different payload.
 */
class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next, string $operation = 'default'): Response
    {
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || trim($key) === '') {
            return ApiResponse::error(
                code: 'INVALID_INPUT',
                message: 'Idempotency-Key header is required for this mutation.',
                status: 400,
                retryable: false,
                fields: ['Idempotency-Key' => ['Provide a unique Idempotency-Key header (16-128 characters).']],
            );
        }

        $trimmedKey = trim($key);
        if (strlen($trimmedKey) < 8 || strlen($trimmedKey) > 128) {
            return ApiResponse::error(
                code: 'INVALID_INPUT',
                message: 'Idempotency-Key must be between 8 and 128 characters.',
                status: 400,
            );
        }

        $actorId = $request->user()?->id;
        $payloadHash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        $existing = DB::table('idempotency_keys')
            ->where('actor_user_id', $actorId)
            ->where('operation', $operation)
            ->where('idempotency_key', $trimmedKey)
            ->where('expires_at', '>', now()->utc())
            ->first();

        if ($existing !== null) {
            if (! hash_equals((string) $existing->request_hash, $payloadHash)) {
                return ApiResponse::error(
                    code: 'IDEMPOTENCY_PAYLOAD_MISMATCH',
                    message: 'Idempotency-Key was already used with a different request payload.',
                    status: 422,
                    retryable: false,
                );
            }

            if ($existing->response_status !== null && $existing->response_body !== null) {
                $decoded = json_decode((string) $existing->response_body, true);

                return response()->json(
                    $decoded,
                    (int) $existing->response_status,
                    ['X-Idempotent-Replay' => 'true', 'X-Request-Id' => ApiResponse::requestId($request)]
                );
            }

            return ApiResponse::error(
                code: 'CONCURRENT_REQUEST_IN_FLIGHT',
                message: 'An identical request with this Idempotency-Key is currently processing.',
                status: 409,
                retryable: true,
            );
        }

        $recordId = DB::table('idempotency_keys')->insertGetId([
            'actor_user_id' => $actorId,
            'operation' => $operation,
            'idempotency_key' => $trimmedKey,
            'request_hash' => $payloadHash,
            'locked_until' => now()->utc()->addSeconds(30),
            'expires_at' => now()->utc()->addDays(7),
            'created_at' => now()->utc(),
            'updated_at' => now()->utc(),
        ]);

        /** @var Response $response */
        $response = $next($request);

        if ($response instanceof JsonResponse && $response->getStatusCode() < 500) {
            DB::table('idempotency_keys')
                ->where('id', $recordId)
                ->update([
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $response->getContent(),
                    'locked_until' => null,
                    'updated_at' => now()->utc(),
                ]);
        } else {
            DB::table('idempotency_keys')->where('id', $recordId)->delete();
        }

        return $response;
    }
}
