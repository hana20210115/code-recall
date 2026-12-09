<?php

namespace Database\Factories;

use App\Models\Card;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Card>
 */
class CardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $categories = ['laravel', 'php', 'react', 'typescript', 'sql', 'git', 'design', 'other'];

        return [
            // 所有ユーザー（指定がなければユーザーも自動で作る）
            'user_id' => User::factory(),

            // 一覧に表示する4列
            'term' => fake()->words(2, true),
            'plain_summary' => fake()->sentence(),
            'usage_context' => fake()->paragraph(),
            'pitfall' => fake()->sentence(),

            'category' => fake()->randomElement($categories),

            // 詳細ドロワーで表示するコードと解説
            'code_example' => fake()->text(200),
            'code_explanation' => fake()->paragraph(),

            // 新規作成したばかりの状態（ステージ0・次回は1日後）
            'review_stage' => 0,
            'next_review_at' => now()->addDay(),
            'last_reviewed_at' => null,
        ];
    }

    /**
     * 復習期限が来ている状態（次回復習日時を1日前にする）
     */
    public function due(): static
    {
        return $this->state(function (array $attributes) {
            return [
                'next_review_at' => now()->subDay(),
            ];
        });
    }
}
