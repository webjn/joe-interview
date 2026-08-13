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
        $user = new User(['role' => 'user']);
        $admin = new User(['role' => 'admin']);

        $this->assertFalse($user->isAdmin());
        $this->assertTrue($admin->isAdmin());
    }
}
