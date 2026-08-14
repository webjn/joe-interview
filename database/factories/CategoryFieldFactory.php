<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\CategoryField;
use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFieldFactory extends Factory
{
    protected $model = CategoryField::class;

    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'external_id' => (string) fake()->unique()->numberBetween(1, 999999),
            'attribute' => fake()->unique()->word(),
            'name' => fake()->words(2, true),
            'type' => 'string',
            'is_required' => false,
            'section' => null,
            // The active() scope filters on this, so every field needs it.
            'metadata' => ['state' => 'active'],
        ];
    }

    public function required(): static
    {
        return $this->state(fn (): array => ['is_required' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'metadata' => [...$attributes['metadata'], 'state' => 'inactive'],
        ]);
    }

    public function enum(bool $multiple = false): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'enum',
            'metadata' => [
                ...$attributes['metadata'],
                'filterType' => $multiple ? 'multiple_choice' : 'single_choice',
            ],
        ]);
    }

    public function integer(?int $min = null, ?int $max = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'integer',
            'metadata' => array_filter([
                ...$attributes['metadata'],
                'minValue' => $min,
                'maxValue' => $max,
            ], fn ($value): bool => $value !== null),
        ]);
    }

    public function text(?int $minLength = null, ?int $maxLength = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'string',
            'metadata' => array_filter([
                ...$attributes['metadata'],
                'minLength' => $minLength,
                'maxLength' => $maxLength,
            ], fn ($value): bool => $value !== null),
        ]);
    }
}
