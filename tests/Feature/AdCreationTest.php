<?php

namespace Tests\Feature;

use App\Models\Ad;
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
     * Check that a child choice must be sent with its matching parent choice.
     */
    public function test_child_choice_must_belong_to_the_selected_parent_choice(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        $this->addMakeAndModelFields($category);
        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        $data['fields']['make'] = 'honda';
        $data['fields']['model'] = 'accord';

        $this->postJson('/api/v1/ads', $data)->assertCreated();

        $data['fields']['make'] = 'toyota';

        $this->postJson('/api/v1/ads', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.model');
    }

    /**
     * Check that an owner can read, update, and delete their own ad.
     */
    public function test_owner_can_manage_their_ad(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        $ad = $this->createAd($user, $category);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ad->id);

        $data = $this->validAdData($category->id);
        $data['title'] = 'Updated Honda Accord';

        $this->putJson("/api/v1/ads/{$ad->id}", $data)
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated Honda Accord')
            ->assertJsonCount(3, 'data.field_values');

        $this->deleteJson("/api/v1/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('ads', ['id' => $ad->id]);
    }

    /**
     * Check that one user cannot manage another user's ad.
     */
    public function test_user_cannot_manage_another_users_ad(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = $this->createCarCategory();
        $ad = $this->createAd($owner, $category);
        Sanctum::actingAs($otherUser);

        $this->getJson("/api/v1/ads/{$ad->id}")->assertForbidden();
        $this->deleteJson("/api/v1/ads/{$ad->id}")->assertForbidden();
    }

    /**
     * Check that an admin can see every ad in the list.
     */
    public function test_admin_can_see_all_ads(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCarCategory();
        $this->createAd(User::factory()->create(), $category);
        $this->createAd(User::factory()->create(), $category);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/ads')
            ->assertOk()
            ->assertJsonCount(2, 'data.data');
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

    /**
     * Add a brand field and a model field whose option depends on the brand.
     */
    private function addMakeAndModelFields(Category $category): void
    {
        $make = CategoryField::create([
            'category_id' => $category->id,
            'external_id' => '280',
            'attribute' => 'make',
            'name' => 'Brand',
            'type' => 'enum',
            'is_required' => true,
            'metadata' => ['state' => 'active', 'filterType' => 'single_choice'],
        ]);

        CategoryFieldOption::insert([
            [
                'category_field_id' => $make->id,
                'external_value' => 'honda',
                'label' => 'Honda',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'category_field_id' => $make->id,
                'external_value' => 'toyota',
                'label' => 'Toyota',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $model = CategoryField::create([
            'category_id' => $category->id,
            'external_id' => '281',
            'attribute' => 'model',
            'name' => 'Model',
            'type' => 'enum',
            'is_required' => true,
            'metadata' => ['state' => 'active', 'filterType' => 'single_choice'],
        ]);

        CategoryFieldOption::create([
            'category_field_id' => $model->id,
            'external_value' => 'accord',
            'parent_external_value' => 'honda',
            'label' => 'Accord',
        ]);
    }

    /**
     * Create a normal ad for tests that do not need dynamic values yet.
     */
    private function createAd(User $user, Category $category): Ad
    {
        return Ad::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'title' => 'Test ad',
            'description' => 'A simple ad used by a test.',
            'price' => 100,
        ]);
    }
}
