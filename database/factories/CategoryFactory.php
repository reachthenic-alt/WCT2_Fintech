<?php

namespace Database\Factories;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->word().' '.fake()->word();

        return [
            'user_id' => User::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'type' => CategoryType::Expense,
            'icon' => 'tag',
            'color' => '#0F766E',
            'is_system' => false,
        ];
    }

    public function income(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => CategoryType::Income,
            'color' => '#059669',
        ]);
    }

    public function system(): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => null,
            'is_system' => true,
        ]);
    }
}
