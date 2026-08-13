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

    /**
     * Check that the sync saves a category, its field, and nested choices.
     */
    public function test_sync_saves_categories_fields_and_nested_choices(): void
    {
        config()->set('olx.cache_store', 'array');
        Http::fake($this->olxResponses());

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
     * Check that a second sync updates the same rows instead of adding copies.
     */
    public function test_sync_updates_existing_rows_without_creating_duplicates(): void
    {
        config()->set('olx.cache_store', 'array');
        Http::fake($this->olxResponses());

        $service = app(OlxCategorySyncService::class);
        $service->sync();

        Category::where('external_id', '23')->update(['name' => 'Old category name']);
        CategoryFieldOption::where('external_value', '26')->update(['label' => 'Old brand name']);
        $summary = $service->sync();

        $this->assertSame(0, $summary['categories']['created']);
        $this->assertSame(2, $summary['categories']['updated']);
        $this->assertSame(0, $summary['fields']['created']);
        $this->assertSame(1, $summary['fields']['updated']);
        $this->assertSame(0, $summary['options']['created']);
        $this->assertSame(2, $summary['options']['updated']);
        $this->assertDatabaseHas('category_field_options', ['external_value' => '26', 'label' => 'Honda']);
        $this->assertSame(2, Category::count());
        $this->assertSame(1, CategoryField::count());
        $this->assertSame(2, CategoryFieldOption::count());
    }

    /**
     * Check that the command finishes and prints its result in the terminal.
     */
    public function test_command_prints_the_sync_summary(): void
    {
        config()->set('olx.cache_store', 'array');
        Http::fake($this->olxResponses());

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
        config()->set('olx.cache_store', 'array');
        Cache::store('array')->put('olx:categories', [], now()->addHours(3));
        Http::fake($this->olxResponses());

        $this->artisan('olx:sync-categories')->assertSuccessful();

        $this->assertDatabaseHas('categories', ['external_id' => '129']);
        Http::assertSentCount(3);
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
            '*/categoryFields?categoryExternalIDs=129' => Http::response(['129' => ['flatFields' => []]]),
            '*/categoryFields?categoryExternalIDs=23' => Http::response([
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
            ]),
        ];
    }
}
