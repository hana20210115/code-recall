<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum は「フロントエンド（許可したドメイン）からのリクエスト」にだけセッションを使わせる。
        // 許可ドメイン（config/sanctum.php の stateful。例：localhost:5173）の先頭を Referer に付けて、SPA からのリクエストとして送る。
        $frontendDomain = config('sanctum.stateful')[0];
        $this->withHeader('Referer', 'http://'.$frontendDomain);
    }

    public function test_ログアウトすると204を返しログイン状態が解除される(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/auth/logout');

        $response->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_ログアウトした後は同じセッションのクッキーで_me_を呼んでも401になる(): void
    {
        User::factory()->create([
            'email' => 'taro@example.com',
            'password' => 'password123',
        ]);
        $sessionCookieName = config('session.cookie');

        // 1. 実際にログインして、ブラウザが受け取るのと同じセッション Cookie を取り出す
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'taro@example.com',
            'password' => 'password123',
        ]);
        $loginResponse->assertOk();
        $sessionId = $loginResponse->getCookie($sessionCookieName)->getValue();

        // テストでは1つのアプリを使い回すため、前のリクエストのログイン状態がメモリに残る。
        // 各リクエストの前にそれを捨てて、「Cookie のセッションだけ」でログインを判断させる。
        $this->app['auth']->forgetGuards();

        // 2. その Cookie を付ければ me が使える（＝Cookie でログインできていることの確認）
        $this->withCookie($sessionCookieName, $sessionId)
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        // 3. 同じ Cookie でログアウトする
        $this->withCookie($sessionCookieName, $sessionId)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->app['auth']->forgetGuards();

        // 4. ログアウト前の Cookie をもう一度使っても、セッションは破棄済みなので 401 になる
        $this->withCookie($sessionCookieName, $sessionId)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_未ログインでログアウトすると401を返す(): void
    {
        $response = $this->postJson('/api/v1/auth/logout');

        $response->assertUnauthorized();
    }
}
