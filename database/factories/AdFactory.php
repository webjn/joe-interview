<?php

namespace Database\Factories;

use App\Models\Ad;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AdFactory extends Factory
{
    protected $model = Ad::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'category_id' => Category::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'price' => fake()->randomFloat(2, 1, 50000),
        ];
    }

    public function for_(User $user): static
    {
        return $this->state(fn (): array => ['user_id' => $user->id]);
    }
}
