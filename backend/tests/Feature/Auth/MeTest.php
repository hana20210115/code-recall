<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 「今日」の回数を数えるので、日付の変わり目にかからない時刻（日本時間 2026-12-18 10:00）に固定する
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Tokyo'));
    }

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
                    // 通常ユーザーは回数制限がないので null
                    'remaining_ai_uses' => null,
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

    public function test_今日まだ使っていないゲストの残り回数は3になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $response = $this->actingAs($guest)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.remaining_ai_uses', 3);
    }

    public function test_今日1回使ったゲストの残り回数は2になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $this->createUsageLogs($guest, 1);

        $response = $this->actingAs($guest)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.remaining_ai_uses', 2);
    }

    public function test_全ゲスト合計の残りのほうが少なければ_そちらの回数になる(): void
    {
        // 他のゲストが今日すでに合計98回使っている（全体の残りは2回）
        $otherGuest = User::factory()->create(['is_guest' => true]);
        $this->createUsageLogs($otherGuest, 98);
        $guest = User::factory()->create(['is_guest' => true]);

        $response = $this->actingAs($guest)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.remaining_ai_uses', 2);
    }

    public function test_今日3回使ったゲストの残り回数は0になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $this->createUsageLogs($guest, 3);

        $response = $this->actingAs($guest)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.remaining_ai_uses', 0);
    }

    public function test_未ログインなら401を返す(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $response->assertUnauthorized();
    }

    /**
     * テストの準備用に、AI 利用の記録を直接 $count 件作る（上限のチェックは通さない）
     */
    private function createUsageLogs(User $user, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $user->aiUsageLogs()->create(['action_type' => 'generate']);
        }
    }
}
