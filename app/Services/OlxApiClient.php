<?php

namespace App\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;

class OlxApiClient
{
    private const BATCH_SIZE = 25;

    public function __construct(private HttpFactory $http) {}

    /**
     * Get the full category tree from OLX, or reuse it from Redis.
     */
    public function categories(): array
    {
        return $this->cache()->remember(
            'olx:categories',
            now()->addHours(config('olx.cache_hours')),
            fn (): array => $this->get('categories'),
        );
    }

    /**
     * Get the fields for one OLX category.
     */
    public function categoryFields(string $categoryExternalId): array
    {
        return $this->categoryFieldsForMany([$categoryExternalId])[$categoryExternalId] ?? [];
    }

    /**
     *  Get the fields for many OLX categories, reusing cached values when possible.
     */
    public function categoryFieldsForMany(array $categoryExternalIds): array
    {
        $resolved = [];
        $missing = [];

        foreach (array_unique($categoryExternalIds) as $categoryExternalId) {
            $cached = $this->cache()->get($this->fieldsCacheKey($categoryExternalId));

            if ($cached === null) {
                $missing[] = $categoryExternalId;

                continue;
            }

            $resolved[$categoryExternalId] = $cached;
        }

        foreach (array_chunk($missing, self::BATCH_SIZE) as $chunk) {
            foreach ($this->fetchCategoryFields($chunk) as $categoryExternalId => $fields) {
                $this->cache()->put(
                    $this->fieldsCacheKey($categoryExternalId),
                    $fields,
                    now()->addHours(config('olx.cache_hours')),
                );

                $resolved[$categoryExternalId] = $fields;
            }
        }

        return $resolved;
    }

    /**
     * Remove the saved category tree before a manual sync asks OLX for fresh data.
     */
    public function forgetCategories(): void
    {
        $this->cache()->forget('olx:categories');
    }

    /**
     * Remove saved fields for one category before asking OLX for fresh data.
     */
    public function forgetCategoryFields(string $categoryExternalId): void
    {
        $this->cache()->forget($this->fieldsCacheKey($categoryExternalId));
    }

    /**
     * Ask OLX for one batch of categories and split the response per category.
     */
    private function fetchCategoryFields(array $categoryExternalIds): array
    {
        $response = $this->get('categoryFields', [
            'categoryExternalIDs' => implode(',', $categoryExternalIds),
        ]);
        $commonFields = data_get($response, 'common_category_fields.flatFields', []);

        $fieldsByCategory = [];

        foreach ($categoryExternalIds as $categoryExternalId) {
            $categoryFields = data_get($response, "{$categoryExternalId}.flatFields", []);

            $fieldsByCategory[$categoryExternalId] = collect([...$categoryFields, ...$commonFields])
                ->unique('attribute')
                ->unique('id')
                ->values()
                ->all();
        }

        return $fieldsByCategory;
    }

    private function fieldsCacheKey(string $categoryExternalId): string
    {
        return "olx:category-fields:{$categoryExternalId}";
    }

    private function cache(): CacheRepository
    {
        return Cache::store(config('olx.cache_store'));
    }

    /**
     * Make one GET request and return the JSON response as an array.
     */
    private function get(string $path, array $query = []): array
    {
        return $this->http
            ->baseUrl(config('olx.base_url'))
            ->acceptJson()
            ->connectTimeout(config('olx.connect_timeout'))
            ->timeout(config('olx.timeout'))
            ->retry(3, 250, throw: false)
            ->get($path, $query)
            ->throw()
            ->json();
    }
}
