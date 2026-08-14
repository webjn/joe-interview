<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryField;
use App\Models\CategoryFieldOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryReadApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Check that categories are returned as a parent and child tree.
     *
     * Fix (DRY-08): built with factories instead of hand-rolled Model::create().
     */
    public function test_categories_are_returned_as_a_tree(): void
    {
        $parent = Category::factory()->create(['external_id' => '1', 'name' => 'Vehicles']);
        $child = Category::factory()->childOf($parent)->create(['external_id' => '2', 'name' => 'Cars']);
        Category::factory()->inactive()->create(['external_id' => '3', 'name' => 'Old category']);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('data.0.children.0.id', $child->id)
            // Fix (CRIT-01): rendered by CategoryResource, so a leaf carries an
            // empty children array rather than whatever the model happened to hold.
            ->assertJsonPath('data.0.children.0.children', []);
    }

    /**
     * Check that a category returns only its active fields and choices.
     */
    public function test_category_fields_include_their_choices(): void
    {
        $category = Category::factory()->create(['external_id' => '1', 'name' => 'Vehicles']);

        $field = CategoryField::factory()->for($category)->enum()->required()->create([
            'attribute' => 'make',
            'name' => 'Brand',
        ]);

        CategoryFieldOption::factory()->for($field, 'categoryField')->create([
            'external_value' => '26',
            'label' => 'Honda',
            'sort_order' => 1,
        ]);

        CategoryField::factory()->for($category)->inactive()->create([
            'attribute' => 'old_field',
            'name' => 'Old field',
        ]);

        $this->getJson("/api/v1/categories/{$category->id}/fields")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attribute', 'make')
            ->assertJsonPath('data.0.is_required', true)
            // Fix (CRIT-01): the choice is exposed as `value`, the string a client
            // must actually submit, instead of the raw external_value column.
            ->assertJsonPath('data.0.options.0.value', '26')
            ->assertJsonPath('data.0.options.0.label', 'Honda');
    }

    /**
     * Fix (CRIT-01): raw models leaked the whole OLX metadata blob to every
     * client. CategoryFieldResource promotes only the limits the server enforces.
     */
    public function test_category_fields_do_not_leak_raw_metadata(): void
    {
        $category = Category::factory()->create();

        CategoryField::factory()->for($category)->integer(1990, 2030)->create([
            'attribute' => 'year',
            'name' => 'Year',
        ]);

        $field = $this->getJson("/api/v1/categories/{$category->id}/fields")
            ->assertOk()
            ->json('data.0');

        $this->assertArrayNotHasKey('metadata', $field);
        $this->assertSame(1990, $field['min_value']);
        $this->assertSame(2030, $field['max_value']);
    }
}
