<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GuestLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * プリセットカードの件数（database/data/preset_cards.json）
     */
    const PRESET_COUNT = 12;

    /**
     * ゲストで最初から「今日の復習」になっているカードの件数
     */
    const DUE_COUNT = 3;

    /**
     * 同じIPアドレスから1時間にゲストログインできる回数
     */
    const LIMIT_PER_HOUR = 5;

    /**
     * 回数制限を超えたときの日本語メッセージ（AppServiceProvider::GUEST_LOGIN_LIMIT_MESSAGE と同じ文言）
     */
    const LIMIT_MESSAGE = '短時間にゲストログインが続いたため、しばらく時間をおいてから再度お試しください。';

    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum は「フロントエンド（許可したドメイン）からのリクエスト」にだけセッションを使わせる。
        // 許可ドメイン（config/sanctum.php の stateful。例：localhost:5173）の先頭を Referer に付けて、SPA からのリクエストとして送る。
        $frontendDomain = config('sanctum.stateful')[0];
        $this->withHeader('Referer', 'http://'.$frontendDomain);
    }

    /**
     * 指定したIPアドレスからゲストログインを送る
     */
    private function guestLoginFrom(string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/auth/guest-login');
    }

    public function test_ゲストログインするとゲストユーザーが作られてログイン状態になる(): void
    {
        $response = $this->guestLoginFrom('203.0.113.1');

        $guest = User::firstOrFail();

        $response->assertCreated()
            ->assertJsonPath('data.id', $guest->id)
            ->assertJsonPath('data.is_guest', true);
        $this->assertAuthenticatedAs($guest);
    }

    public function test_ゲストにはプリセット12件が入り_うち3件が今日の復習になる(): void
    {
        $this->guestLoginFrom('203.0.113.1')->assertCreated();

        $guest = User::firstOrFail();

        $this->assertSame(self::PRESET_COUNT, $guest->cards()->count());
        $this->assertSame(self::DUE_COUNT, $guest->cards()->where('next_review_at', '<=', now())->count());
    }

    public function test_ゲストログインを2回行うと別々のゲストユーザーになる(): void
    {
        $firstId = $this->guestLoginFrom('203.0.113.1')->assertCreated()->json('data.id');
        $secondId = $this->guestLoginFrom('203.0.113.1')->assertCreated()->json('data.id');

        $this->assertNotSame($firstId, $secondId);
        $this->assertSame(2, User::where('is_guest', true)->count());
    }

    public function test_同じipアドレスから5回目までは成功し_6回目は429を返す(): void
    {
        for ($i = 1; $i <= self::LIMIT_PER_HOUR; $i++) {
            $this->guestLoginFrom('203.0.113.1')->assertCreated();
        }

        $response = $this->guestLoginFrom('203.0.113.1');

        $response->assertTooManyRequests()
            ->assertExactJson(['message' => self::LIMIT_MESSAGE])
            // 画面で「いつから再び使えるか」を案内できるよう、あと何秒待てばよいかが返る
            ->assertHeader('Retry-After');
        // 6回目ではゲストユーザーが作られていない
        $this->assertSame(self::LIMIT_PER_HOUR, User::where('is_guest', true)->count());
    }

    public function test_別のipアドレスからなら6回目でも成功する(): void
    {
        for ($i = 1; $i <= self::LIMIT_PER_HOUR; $i++) {
            $this->guestLoginFrom('203.0.113.1')->assertCreated();
        }

        $response = $this->guestLoginFrom('203.0.113.2');

        $response->assertCreated();
    }

    public function test_1時間たてば同じipアドレスから再びゲストログインできる(): void
    {
        for ($i = 1; $i <= self::LIMIT_PER_HOUR; $i++) {
            $this->guestLoginFrom('203.0.113.1')->assertCreated();
        }
        $this->guestLoginFrom('203.0.113.1')->assertTooManyRequests();

        // 1時間の区切りを確実に越えるよう、61分後へ時間を進める
        $this->travel(61)->minutes();

        $this->guestLoginFrom('203.0.113.1')->assertCreated();
    }
}
