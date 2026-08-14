<?php

namespace App\Support;

use App\Enums\ApiResponseType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'Request completed successfully.', int $status = 200, ?array $meta = null): JsonResponse
    {
        return self::make(ApiResponseType::SUCCESS, $message, $data, $status, $meta);
    }

    public static function created(mixed $data = null, string $message = 'Resource created successfully.', ?array $meta = null): JsonResponse
    {
        return self::make(ApiResponseType::SUCCESS, $message, $data, 201, $meta);
    }

    public static function paginated(ResourceCollection $collection, string $message = 'Request completed successfully.', int $status = 200): JsonResponse
    {
        $payload = $collection->response()->getData(true);
        $meta = $payload['meta'] ?? [];

        return self::make(ApiResponseType::SUCCESS, $message, $payload['data'] ?? [], $status, [
            'pagination' => [
                'current_page' => $meta['current_page'] ?? 1,
                'per_page' => $meta['per_page'] ?? 0,
                'total' => $meta['total'] ?? 0,
                'last_page' => $meta['last_page'] ?? 1,
                'from' => $meta['from'] ?? null,
                'to' => $meta['to'] ?? null,
            ],
        ]);
    }

    public static function unauthenticated(string $message = 'Authentication is required to access this resource.'): JsonResponse
    {
        return self::error($message, 401);
    }

    public static function forbidden(string $message = 'You are not allowed to perform this action.'): JsonResponse
    {
        return self::error($message, 403);
    }

    public static function notFound(string $message = 'The requested resource was not found.'): JsonResponse
    {
        return self::error($message, 404);
    }

    public static function error(string $message, int $status = 500, ?array $errors = null): JsonResponse
    {
        return self::make(ApiResponseType::ERROR, $message, null, $status, null, $errors);
    }

    public static function validation(array $errors, string $message = 'The submitted data is invalid.'): JsonResponse
    {
        return self::make(ApiResponseType::VALIDATION_ERROR, $message, null, 422, null, $errors);
    }

    private static function make(ApiResponseType $type, string $message, mixed $data, int $status, ?array $meta = null, ?array $errors = null): JsonResponse
    {
        $payload = [
            'success' => $type === ApiResponseType::SUCCESS,
            'type' => $type->value,
            'message' => $message,
            'data' => $data,
        ];

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }
}
