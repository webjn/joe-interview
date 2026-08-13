<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryField;
use App\Models\CategoryFieldOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdCreationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Check that a user can create an ad with valid dynamic fields.
     */
    public function test_user_can_create_an_ad_with_valid_category_fields(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/ads', $this->validAdData($category->id))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonCount(3, 'data.field_values');

        $this->assertDatabaseCount('ads', 1);
        $this->assertDatabaseCount('ad_field_values', 3);
    }

    /**
     * Check that a required category field cannot be left out.
     */
    public function test_required_category_field_is_checked(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        unset($data['fields']['year']);

        $this->postJson('/api/v1/ads', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.year');

        $this->assertDatabaseCount('ads', 0);
    }

    /**
     * Check that a choice from another category is rejected.
     */
    public function test_invalid_choice_is_rejected(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        $data['fields']['condition'] = 'not-an-option';

        $this->postJson('/api/v1/ads', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.condition');
    }

    /**
     * Check that a number outside the OLX limits is rejected.
     */
    public function test_number_limits_are_checked(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        $data['fields']['year'] = 1980;

        $this->postJson('/api/v1/ads', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.year');
    }

    /**
     * Check that an unknown field is rejected instead of being saved.
     */
    public function test_unknown_category_field_is_rejected(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        $data['fields']['unknown_field'] = 'value';

        $this->postJson('/api/v1/ads', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.unknown_field');
    }

    /**
     * Create a small category with fields that behave like the synced OLX data.
     */
    private function createCarCategory(): Category
    {
        $category = Category::create([
            'external_id' => '23',
            'name' => 'Cars for Sale',
            'is_active' => true,
        ]);

        $condition = CategoryField::create([
            'category_id' => $category->id,
            'external_id' => '2559',
            'attribute' => 'condition',
            'name' => 'Condition',
            'type' => 'enum',
            'is_required' => true,
            'metadata' => ['state' => 'active', 'filterType' => 'single_choice'],
        ]);

        CategoryFieldOption::create([
            'category_field_id' => $condition->id,
            'external_value' => 'new',
            'label' => 'New',
        ]);

        CategoryField::create([
            'category_id' => $category->id,
            'external_id' => '278',
            'attribute' => 'year',
            'name' => 'Year',
            'type' => 'integer',
            'is_required' => true,
            'metadata' => ['state' => 'active', 'minValue' => 1990, 'maxValue' => 2030],
        ]);

        CategoryField::create([
            'category_id' => $category->id,
            'external_id' => '279',
            'attribute' => 'mileage',
            'name' => 'Mileage',
            'type' => 'integer',
            'is_required' => false,
            'metadata' => ['state' => 'active', 'minValue' => 0],
        ]);

        return $category;
    }

    /**
     * Return a valid request body used by the ad creation tests.
     */
    private function validAdData(int $categoryId): array
    {
        return [
            'category_id' => $categoryId,
            'title' => 'Honda Accord 2020',
            'description' => 'Clean car in good condition.',
            'price' => 12000,
            'fields' => [
                'condition' => 'new',
                'year' => 2020,
                'mileage' => 50000,
            ],
        ];
    }
}
