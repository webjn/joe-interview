<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryField;
use App\Models\CategoryFieldOption;
use App\Services\OlxCategorySyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OlxCategorySyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('olx.cache_store', 'array');

        // Fix (MED-01): the old fakes were keyed to one-category-per-request URLs.
        // Once the client started batching, nothing matched and Laravel sent the
        // requests for real — the suite was quietly calling the live OLX API and
        // asserting against production data. This makes a stray request fail loudly.
        Http::preventStrayRequests();
        Http::fake($this->olxResponses());
    }

    /**
     * Check that the sync saves a category, its field, and nested choices.
     */
    public function test_sync_saves_categories_fields_and_nested_choices(): void
    {
        app(OlxCategorySyncService::class)->sync();

        $category = Category::where('external_id', '23')->firstOrFail();
        $field = CategoryField::where('category_id', $category->id)->where('attribute', 'make')->firstOrFail();

        $this->assertSame('Cars for Sale', $category->name);
        $this->assertSame('129', $category->parent_external_id);
        $this->assertTrue($field->is_required);
        $this->assertDatabaseHas('category_field_options', [
            'category_field_id' => $field->id,
            'external_value' => '26',
            'parent_external_value' => null,
            'label' => 'Honda',
        ]);
        $this->assertDatabaseHas('category_field_options', [
            'category_field_id' => $field->id,
            'external_value' => '17',
            'parent_external_value' => '26',
            'label' => 'Accord Hybrid',
        ]);
    }

    /**
     * Fix (MED-10): the response carries a second top-level key,
     * `common_category_fields`, holding fields that apply to every category. Only
     * the numeric key was read, so those were silently dropped on every sync.
     */
    public function test_sync_imports_the_shared_common_category_fields(): void
    {
        app(OlxCategorySyncService::class)->sync();

        foreach (['23', '129'] as $externalId) {
            $category = Category::where('external_id', $externalId)->firstOrFail();

            $this->assertDatabaseHas('category_fields', [
                'category_id' => $category->id,
                'attribute' => 'price',
            ]);
        }
    }

    /**
     * Fix (MED-01): one request per category became one batched request for all
     * of them — 6 instead of 135 against the real tree.
     */
    public function test_category_fields_are_fetched_in_one_batched_request(): void
    {
        app(OlxCategorySyncService::class)->sync();

        // One call for the category tree, one batched call for every category's
        // fields, rather than one call per category.
        Http::assertSentCount(2);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'categoryFields')
            && str_contains(urldecode($request->url()), 'categoryExternalIDs=129,23'));
    }

    /**
     * Check that a second sync updates the same rows instead of adding copies.
     */
    public function test_sync_updates_existing_rows_without_creating_duplicates(): void
    {
        $service = app(OlxCategorySyncService::class);
        $service->sync();

        Category::where('external_id', '23')->update(['name' => 'Old category name']);
        CategoryFieldOption::where('external_value', '26')->update(['label' => 'Old brand name']);
        $summary = $service->sync();

        $this->assertSame(0, $summary['categories']['created']);
        $this->assertSame(2, $summary['categories']['updated']);
        $this->assertSame(0, $summary['fields']['created']);
        // `make` on category 23, plus the shared `price` field on both categories.
        $this->assertSame(3, $summary['fields']['updated']);
        $this->assertSame(0, $summary['options']['created']);
        $this->assertSame(2, $summary['options']['updated']);
        $this->assertDatabaseHas('category_field_options', ['external_value' => '26', 'label' => 'Honda']);
        $this->assertSame(2, Category::count());
        $this->assertSame(3, CategoryField::count());
        $this->assertSame(2, CategoryFieldOption::count());
    }

    /**
     * Check that the command finishes and prints its result in the terminal.
     */
    public function test_command_prints_the_sync_summary(): void
    {
        $this->artisan('olx:sync-categories')
            ->expectsOutput('Starting OLX category sync...')
            ->expectsOutput('OLX category sync finished.')
            ->assertSuccessful();
    }

    /**
     * Check that the command removes old OLX cache values before it starts.
     */
    public function test_command_fetches_fresh_data_instead_of_using_old_cache(): void
    {
        Cache::store('array')->put('olx:categories', [], now()->addHours(3));

        $this->artisan('olx:sync-categories')->assertSuccessful();

        $this->assertDatabaseHas('categories', ['external_id' => '129']);
        Http::assertSentCount(2);
    }

    /**
     * Return a small OLX response that is easy to use in the sync tests.
     */
    private function olxResponses(): array
    {
        return [
            '*/categories' => Http::response([
                [
                    'id' => 1,
                    'name' => 'Vehicles',
                    'external_id' => '129',
                    'slug' => 'vehicles',
                    'children' => [
                        [
                            'id' => 51,
                            'name' => 'Cars for Sale',
                            'external_id' => '23',
                            'slug' => 'cars-for-sale',
                            'children' => [],
                        ],
                    ],
                ],
            ]),
            // Fix (MED-01): matches the batched request the client now sends.
            '*/categoryFields*' => Http::response([
                '129' => ['flatFields' => []],
                '23' => [
                    'flatFields' => [
                        [
                            'id' => 273,
                            'attribute' => 'make',
                            'name' => 'Brand',
                            'valueType' => 'enum',
                            'filterType' => 'single_choice',
                            'isMandatory' => true,
                            'groupIndex' => 1,
                            'state' => 'active',
                            'choices' => [
                                [
                                    'value' => '26',
                                    'label' => 'Honda',
                                    'id' => 18736,
                                    'children' => [
                                        ['value' => '17', 'label' => 'Accord Hybrid', 'id' => 19096],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                // Fix (MED-10): the shared block the sync used to ignore.
                'common_category_fields' => [
                    'flatFields' => [
                        [
                            'id' => 900,
                            'attribute' => 'price',
                            'name' => 'Price',
                            'valueType' => 'float',
                            'isMandatory' => false,
                            'state' => 'active',
                            'choices' => [],
                        ],
                    ],
                ],
            ]),
        ];
    }
}
