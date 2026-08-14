<?php

namespace Tests\Unit;

use App\Models\Ad;
use App\Models\AdFieldValue;
use App\Models\Category;
use App\Models\CategoryField;
use App\Models\CategoryFieldOption;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class ModelRelationshipsTest extends TestCase
{
    public function test_category_relationships_are_defined(): void
    {
        $category = new Category;

        $this->assertInstanceOf(HasMany::class, $category->fields());
        $this->assertSame(CategoryField::class, $category->fields()->getRelated()::class);
        $this->assertInstanceOf(HasMany::class, $category->ads());
        $this->assertSame(Ad::class, $category->ads()->getRelated()::class);
    }

    public function test_dynamic_field_relationships_are_defined(): void
    {
        $field = new CategoryField;
        $option = new CategoryFieldOption;
        $value = new AdFieldValue;

        $this->assertInstanceOf(BelongsTo::class, $field->category());
        $this->assertInstanceOf(HasMany::class, $field->options());
        $this->assertInstanceOf(HasMany::class, $field->adFieldValues());
        $this->assertInstanceOf(BelongsTo::class, $option->categoryField());
        $this->assertInstanceOf(BelongsTo::class, $value->ad());
        $this->assertInstanceOf(BelongsTo::class, $value->categoryField());
    }

    public function test_ad_and_user_relationships_are_defined(): void
    {
        $ad = new Ad;
        $user = new User;

        $this->assertInstanceOf(BelongsTo::class, $ad->user());
        $this->assertInstanceOf(BelongsTo::class, $ad->category());
        $this->assertInstanceOf(HasMany::class, $ad->fieldValues());
        $this->assertInstanceOf(HasMany::class, $user->ads());
    }

    /**
     * Check the helper method for user and admin roles.
     */
    public function test_user_role_helpers(): void
    {
        // Fix (MED-03): `role` is no longer mass-assignable, so it has to be set
        // explicitly rather than passed through the constructor. That is the
        // whole point of the change — a client cannot hand us a role either.
        $user = (new User)->forceFill(['role' => 'user']);
        $admin = (new User)->forceFill(['role' => 'admin']);

        $this->assertFalse($user->isAdmin());
        $this->assertTrue($admin->isAdmin());
    }

    /**
     * Fix (MED-03): guards the mass-assignment hole directly.
     */
    public function test_role_cannot_be_mass_assigned(): void
    {
        $user = new User(['name' => 'Mallory', 'email' => 'm@example.com', 'role' => 'admin']);

        $this->assertNull($user->role);
        $this->assertFalse($user->isAdmin());
    }

    /**
     * Fix (HIGH-05): tokens are scoped to the holder's role instead of being
     * issued with Sanctum's wildcard ability.
     */
    public function test_token_abilities_depend_on_the_role(): void
    {
        $user = (new User)->forceFill(['role' => 'user']);
        $admin = (new User)->forceFill(['role' => 'admin']);

        $this->assertNotContains('ads:manage-any', $user->tokenAbilities());
        $this->assertContains('ads:manage-any', $admin->tokenAbilities());
    }
}
