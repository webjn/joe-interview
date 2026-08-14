<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        return [
            'external_id' => (string) fake()->unique()->numberBetween(1, 999999),
            'name' => fake()->unique()->words(2, true),
            'slug' => fake()->unique()->slug(2),
            'parent_external_id' => null,
            'is_active' => true,
            'metadata' => [],
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function childOf(Category $parent): static
    {
        return $this->state(fn (): array => ['parent_external_id' => $parent->external_id]);
    }
}
