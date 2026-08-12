<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RedisConnectionTest extends TestCase
{
    public function test_redis_cache_store_can_write_and_read(): void
    {
        Cache::store('redis')->put('redis-health-check', 'redis-is-working', 100);
        $this->assertSame('redis-is-working', Cache::store('redis')->get('redis-health-check'));
        Cache::store('redis')->forget('redis-health-check');
    }
}
