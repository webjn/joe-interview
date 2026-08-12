<?php

namespace App\Support;

use App\Enums\ApiResponseType;
use Illuminate\Http\JsonResponse;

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