<?php

namespace Database\Factories;

use App\Models\CategoryField;
use App\Models\CategoryFieldOption;
use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFieldOptionFactory extends Factory
{
    protected $model = CategoryFieldOption::class;

    public function definition(): array
    {
        return [
            'category_field_id' => CategoryField::factory(),
            'external_value' => (string) fake()->unique()->numberBetween(1, 999999),
            'parent_external_value' => null,
            'label' => fake()->words(2, true),
            'sort_order' => 0,
            'metadata' => [],
        ];
    }

    /**
     * A choice that only applies when its parent choice was selected.
     */
    public function childOf(CategoryFieldOption|string $parent): static
    {
        $parentValue = $parent instanceof CategoryFieldOption ? $parent->external_value : $parent;

        return $this->state(fn (): array => ['parent_external_value' => $parentValue]);
    }
}
