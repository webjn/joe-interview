<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Fix (TEST-01): this is an infrastructure smoke test, not a feature test.
 * phpunit.xml sets CACHE_STORE=array so the suite stays hermetic, but this test
 * bypassed that by naming the store explicitly and opened a real socket to
 * 127.0.0.1:6379 through phpredis. On any machine without Redis running,
 * `php artisan test` failed here — on a connectivity check rather than on
 * application logic — which is the first thing a reviewer runs.
 *
 * It is now excluded by default via the `redis` group in phpunit.xml. Run it
 * deliberately when you want to verify the connection:
 *
 *     php artisan test --group=redis
 */
#[Group('redis')]
class RedisConnectionTest extends TestCase
{
    public function test_redis_cache_store_can_write_and_read(): void
    {
        Cache::store('redis')->put('redis-health-check', 'redis-is-working', 100);
        $this->assertSame('redis-is-working', Cache::store('redis')->get('redis-health-check'));
        Cache::store('redis')->forget('redis-health-check');
    }
}
