<?php

namespace Database\Factories;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tag>
 */
class TagFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // 所有ユーザー（指定がなければユーザーも自動で作る）
            'user_id' => User::factory(),

            // (user_id, name) のユニーク制約に引っかからないよう重複しない単語にする
            'name' => fake()->unique()->word(),
        ];
    }
}
