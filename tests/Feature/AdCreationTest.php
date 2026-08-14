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
            // Fix (CRIT-01): AdResource renames the relation to `fields` and
            // returns price as a number rather than the "12000.00" string
            // Eloquent's decimal cast produced.
            ->assertJsonPath('data.price', 12000)
            ->assertJsonPath('data.category.name', 'Cars for Sale')
            ->assertJsonCount(3, 'data.fields');

        $this->assertDatabaseCount('ads', 1);
        $this->assertDatabaseCount('ad_field_values', 3);
    }

    /**
     * Fix (CRIT-01): the resource must not leak columns the API never promised.
     */
    public function test_ad_response_is_shaped_by_the_resource(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/ads', $this->validAdData($category->id))
            ->assertCreated()
            ->json('data');

        $this->assertSame(
            ['id', 'user_id', 'category_id', 'title', 'description', 'price', 'category', 'fields', 'created_at', 'updated_at'],
            array_keys($response),
        );

        $this->assertArrayNotHasKey('metadata', $response['category']);
        $this->assertArrayHasKey('attribute', $response['fields'][0]);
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
            ->assertJsonValidationErrors('fields.year')
            // Fix (HIGH-03): validation failures now use the same envelope as
            // every other response instead of Laravel's bare shape.
            ->assertJsonPath('success', false)
            ->assertJsonPath('type', 'validation_error');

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
     * Fix (MED-08): price had no upper bound, so a value beyond decimal(12,2)
     * raised a database error that surfaced as a 500 rather than a 422.
     */
    public function test_price_above_the_column_limit_is_rejected(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        $data['price'] = 99999999999999;

        $this->postJson('/api/v1/ads', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price');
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
     * Fix (HIGH-04): the parent check used to scan every submitted field for the
     * parent value, so an unrelated free-text field holding the same string
     * satisfied it. Here `notes` carries "honda" while `make` says "toyota" —
     * this passed before the fix and must now be rejected.
     */
    public function test_parent_choice_cannot_be_faked_by_an_unrelated_field(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        $this->addMakeAndModelFields($category);

        CategoryField::factory()->for($category)->text()->create([
            'attribute' => 'notes',
            'name' => 'Notes',
        ]);

        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        $data['fields']['make'] = 'toyota';
        $data['fields']['model'] = 'accord';
        $data['fields']['notes'] = 'honda';

        $this->postJson('/api/v1/ads', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.model');

        $this->assertDatabaseCount('ads', 0);
    }

    /**
     * Check that an owner can read, update, and delete their own ad.
     */
    public function test_owner_can_manage_their_ad(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        $ad = Ad::factory()->create(['user_id' => $user->id, 'category_id' => $category->id]);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ad->id);

        $data = $this->validAdData($category->id);
        $data['title'] = 'Updated Honda Accord';

        $this->putJson("/api/v1/ads/{$ad->id}", $data)
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated Honda Accord')
            ->assertJsonCount(3, 'data.fields');

        $this->deleteJson("/api/v1/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('ads', ['id' => $ad->id]);
    }

    /**
     * Fix (DRY-06): UpdateAdRequest used to drop the dynamic rules entirely, so
     * an update accepted category fields a create would have rejected.
     */
    public function test_update_enforces_the_same_dynamic_rules_as_create(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        $ad = Ad::factory()->create(['user_id' => $user->id, 'category_id' => $category->id]);
        Sanctum::actingAs($user);

        $data = $this->validAdData($category->id);
        $data['fields']['year'] = 1980;

        $this->putJson("/api/v1/ads/{$ad->id}", $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.year');
    }

    /**
     * Check that one user cannot manage another user's ad.
     */
    public function test_user_cannot_manage_another_users_ad(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = $this->createCarCategory();
        $ad = Ad::factory()->create(['user_id' => $owner->id, 'category_id' => $category->id]);
        Sanctum::actingAs($otherUser);

        $this->getJson("/api/v1/ads/{$ad->id}")
            ->assertForbidden()
            // Fix (HIGH-03): 403 responses now use the standard envelope.
            ->assertJsonPath('success', false);

        $this->deleteJson("/api/v1/ads/{$ad->id}")->assertForbidden();
    }

    /**
     * Check that an admin can see every ad in the list.
     */
    public function test_admin_can_see_all_ads(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCarCategory();
        Ad::factory()->create(['category_id' => $category->id]);
        Ad::factory()->create(['category_id' => $category->id]);
        Sanctum::actingAs($admin);

        // Fix (CRIT-01): the paginator used to be nested inside our envelope,
        // giving the awkward `data.data` path. Records are now at `data` and the
        // page info at `meta.pagination`.
        $this->getJson('/api/v1/ads')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 2);
    }

    /**
     * Fix (CRIT-02): the assessment names GET /api/v1/my-ads and it did not exist.
     */
    public function test_my_ads_returns_only_the_authenticated_users_ads(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Ad::factory()->create(['user_id' => $user->id, 'category_id' => $category->id]);
        Ad::factory()->create(['category_id' => $category->id]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/my-ads')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $user->id)
            ->assertJsonPath('meta.pagination.total', 1);
    }

    /**
     * Fix (CRIT-02): "my ads" means mine even for an admin, who can still see
     * everything through GET /ads.
     */
    public function test_my_ads_is_scoped_to_the_owner_even_for_an_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->createCarCategory();
        Ad::factory()->create(['user_id' => $admin->id, 'category_id' => $category->id]);
        Ad::factory()->create(['category_id' => $category->id]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/my-ads')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/ads')->assertOk()->assertJsonCount(2, 'data');
    }

    /**
     * Fix (CRIT-02): my-ads must be paginated, as the assessment requires.
     */
    public function test_my_ads_is_paginated_with_a_capped_page_size(): void
    {
        $user = User::factory()->create();
        $category = $this->createCarCategory();
        Ad::factory()->count(3)->create(['user_id' => $user->id, 'category_id' => $category->id]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/my-ads?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.per_page', 2)
            ->assertJsonPath('meta.pagination.last_page', 2);

        // Fix (MED-09): an uncapped per_page is its own denial-of-service vector.
        $this->getJson('/api/v1/my-ads?per_page=5000')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    /**
     * Fix (CRIT-02): the endpoint is protected, like the rest of the ad routes.
     */
    public function test_my_ads_requires_authentication(): void
    {
        $this->getJson('/api/v1/my-ads')->assertUnauthorized();
    }

    /**
     * Create a small category with fields that behave like the synced OLX data.
     *
     * Fix (DRY-08): built with factories now instead of ~90 lines of
     * Model::create() calls.
     */
    private function createCarCategory(): Category
    {
        $category = Category::factory()->create([
            'external_id' => '23',
            'name' => 'Cars for Sale',
        ]);

        $condition = CategoryField::factory()->for($category)->enum()->required()->create([
            'attribute' => 'condition',
            'name' => 'Condition',
        ]);

        CategoryFieldOption::factory()->for($condition, 'categoryField')->create([
            'external_value' => 'new',
            'label' => 'New',
        ]);

        CategoryField::factory()->for($category)->required()->integer(1990, 2030)->create([
            'attribute' => 'year',
            'name' => 'Year',
        ]);

        CategoryField::factory()->for($category)->integer(0)->create([
            'attribute' => 'mileage',
            'name' => 'Mileage',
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
        $make = CategoryField::factory()->for($category)->enum()->required()->create([
            'attribute' => 'make',
            'name' => 'Brand',
        ]);

        CategoryFieldOption::factory()->for($make, 'categoryField')->create([
            'external_value' => 'honda',
            'label' => 'Honda',
        ]);

        CategoryFieldOption::factory()->for($make, 'categoryField')->create([
            'external_value' => 'toyota',
            'label' => 'Toyota',
        ]);

        $model = CategoryField::factory()->for($category)->enum()->required()->create([
            'attribute' => 'model',
            'name' => 'Model',
        ]);

        CategoryFieldOption::factory()->for($model, 'categoryField')->childOf('honda')->create([
            'external_value' => 'accord',
            'label' => 'Accord',
        ]);
    }
}
