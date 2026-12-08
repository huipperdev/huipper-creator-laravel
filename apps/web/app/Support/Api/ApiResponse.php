<?php

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ApiResponse
{
    public static function requestId(?Request $request = null): string
    {
        $req = $request ?? (app()->bound('request') ? request() : null);
        if ($req !== null) {
            $existing = $req->attributes->get('request_id');
            if (is_string($existing) && $existing !== '') {
                return $existing;
            }
            $header = $req->header('X-Request-Id');
            $resolved = (is_string($header) && strlen($header) <= 128 && $header !== '')
                ? $header
                : (string) Str::uuid();
            $req->attributes->set('request_id', $resolved);

            return $resolved;
        }

        return (string) Str::uuid();
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     */
    public static function success(
        mixed $data,
        int $status = 200,
        array $meta = [],
        array $headers = [],
    ): JsonResponse {
        $reqId = self::requestId();

        return response()->json([
            'data' => $data,
            'meta' => array_merge(['request_id' => $reqId], $meta),
        ], $status, array_merge(['X-Request-Id' => $reqId], $headers));
    }

    /**
     * @param  array<string, list<string>>  $fields
     */
    public static function error(
        string $code,
        string $message,
        int $status,
        bool $retryable = false,
        array $fields = [],
    ): JsonResponse {
        $reqId = self::requestId();
        $errorPayload = [
            'code' => $code,
            'message' => $message,
            'request_id' => $reqId,
            'retryable' => $retryable,
        ];

        if ($fields !== []) {
            $errorPayload['fields'] = $fields;
        }

        return response()->json([
            'error' => $errorPayload,
        ], $status, ['X-Request-Id' => $reqId]);
    }
}
