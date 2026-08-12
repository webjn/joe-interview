<?php

namespace Tests\Unit;

use App\Enums\ApiResponseType;
use App\Support\ApiResponse;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_success_response_contains_a_typed_payload(): void
    {
        $response = ApiResponse::created(['id' => 1], 'Advertisement created.');
        $payload = $response->getData(true);
        $this->assertSame(201, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertSame(ApiResponseType::SUCCESS->value, $payload['type']);
        $this->assertSame(['id' => 1], $payload['data']);
    }

    public function test_validation_response_contains_typed_errors(): void
    {
        $response = ApiResponse::validation(['title' => ['The title field is required.']]);
        $payload = $response->getData(true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertSame(ApiResponseType::VALIDATION_ERROR->value, $payload['type']);
        $this->assertArrayHasKey('title', $payload['errors']);
    }
}
