<?php

namespace App\Modules\Core\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Consistent JSON envelope for /api/v1:
 *   { "data": ..., "message": "...", "meta": {...} }  or  { "message": "...", "code": "...", "errors": {...} }
 */
final class ApiResponse
{
    /** @param array<string, mixed> $meta */
    public static function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        if ($data instanceof ResourceCollection || $data instanceof JsonResource) {
            $payload = $data->response()->getData(true);
        } else {
            $payload = ['data' => $data];
        }

        if ($message !== null) {
            $payload['message'] = __($message);
        }
        if ($meta) {
            $payload['meta'] = array_merge($payload['meta'] ?? [], $meta);
        }

        return response()->json($payload, $status);
    }

    /** @param array<string, mixed> $errors */
    public static function error(string $message, int $status = 422, string $code = 'error', array $errors = []): JsonResponse
    {
        return response()->json(array_filter([
            'message' => __($message),
            'code' => $code,
            'errors' => $errors ?: null,
        ], fn ($v) => $v !== null), $status);
    }
}
