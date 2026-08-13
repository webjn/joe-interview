<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;

class OlxApiClient
{
    public function __construct(private HttpFactory $http) {}

    /**
     * Get the full category tree from OLX, or reuse it from Redis for three hours.
     */
    public function categories(): array
    {
        return Cache::store(config('olx.cache_store'))
            ->remember('olx:categories', now()->addHours(config('olx.cache_hours')), function (): array {
                return $this->get('categories');
            });
    }

    /**
     * Get the fields for one OLX category, or reuse them from Redis for three hours.
     */
    public function categoryFields(string $categoryExternalId): array
    {
        return Cache::store(config('olx.cache_store'))
            ->remember("olx:category-fields:{$categoryExternalId}", now()->addHours(config('olx.cache_hours')), function () use ($categoryExternalId): array {
                return $this->get('categoryFields', ['categoryExternalIDs' => $categoryExternalId]);
            });
    }

    /**
     * Remove the saved category tree before a manual sync asks OLX for fresh data.
     */
    public function forgetCategories(): void
    {
        Cache::store(config('olx.cache_store'))->forget('olx:categories');
    }

    /**
     * Remove saved fields for one category before asking OLX for fresh data.
     */
    public function forgetCategoryFields(string $categoryExternalId): void
    {
        Cache::store(config('olx.cache_store'))->forget("olx:category-fields:{$categoryExternalId}");
    }

    /**
     * Make one GET request and return the JSON response as an array.
     */
    private function get(string $path, array $query = []): array
    {
        return $this->http
            ->baseUrl(config('olx.base_url'))
            ->acceptJson()
            ->get($path, $query)
            ->throw()
            ->json();
    }
}
