<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_ログイン中の通常ユーザーの情報を返す(): void
    {
        $user = User::factory()->create([
            'name' => '山田太郎',
            'email' => 'taro@example.com',
            // Factory は is_guest を指定しないため、actingAs に渡すモデルでは未設定（null）になる。
            // 実際のリクエストでは DB から読み直されて false になるので、それに合わせて明示する。
            'is_guest' => false,
        ]);

        $response = $this->actingAs($user)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => '山田太郎',
                    'email' => 'taro@example.com',
                    'is_guest' => false,
                ],
            ]);
    }

    public function test_ゲストユーザーのときは_is_guest_が_true_になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $response = $this->actingAs($guest)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.is_guest', true);
    }

    public function test_パスワードなどの秘密の項目は返さない(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
    }

    public function test_未ログインなら401を返す(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $response->assertUnauthorized();
    }
}
