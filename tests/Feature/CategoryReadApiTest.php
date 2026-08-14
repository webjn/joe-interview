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
     */
    public function test_categories_are_returned_as_a_tree(): void
    {
        $parent = Category::create([
            'external_id' => '1',
            'name' => 'Vehicles',
            'is_active' => true,
        ]);

        $child = Category::create([
            'external_id' => '2',
            'name' => 'Cars',
            'parent_external_id' => $parent->external_id,
            'is_active' => true,
        ]);

        Category::create([
            'external_id' => '3',
            'name' => 'Old category',
            'is_active' => false,
        ]);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('data.0.children.0.id', $child->id);
    }

    /**
     * Check that a category returns only its active fields and choices.
     */
    public function test_category_fields_include_their_choices(): void
    {
        $category = Category::create([
            'external_id' => '1',
            'name' => 'Vehicles',
            'is_active' => true,
        ]);

        $field = CategoryField::create([
            'category_id' => $category->id,
            'external_id' => '10',
            'attribute' => 'make',
            'name' => 'Brand',
            'type' => 'enum',
            'is_required' => true,
            'metadata' => ['state' => 'active'],
        ]);

        CategoryFieldOption::create([
            'category_field_id' => $field->id,
            'external_value' => '26',
            'label' => 'Honda',
            'sort_order' => 1,
        ]);

        CategoryField::create([
            'category_id' => $category->id,
            'external_id' => '11',
            'attribute' => 'old_field',
            'name' => 'Old field',
            'type' => 'string',
            'is_required' => false,
            'metadata' => ['state' => 'inactive'],
        ]);

        $this->getJson("/api/v1/categories/{$category->id}/fields")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attribute', 'make')
            ->assertJsonPath('data.0.options.0.label', 'Honda');
    }
}
