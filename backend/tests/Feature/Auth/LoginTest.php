<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ログイン失敗時に返る日本語メッセージ（LoginController::FAILED_MESSAGE と同じ文言）
     */
    const FAILED_MESSAGE = 'メールアドレスまたはパスワードが正しくありません。';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum は「フロントエンド（許可したドメイン）からのリクエスト」にだけセッションを使わせる。
        // 許可ドメイン（config/sanctum.php の stateful。例：localhost:5173）の先頭を Referer に付けて、SPA からのリクエストとして送る。
        $frontendDomain = config('sanctum.stateful')[0];
        $this->withHeader('Referer', 'http://'.$frontendDomain);

        // ログインに使う登録済みユーザー（password はモデルが自動でハッシュ化して保存する）
        $this->user = User::factory()->create([
            'name' => '山田太郎',
            'email' => 'taro@example.com',
            'password' => 'password123',
            'is_guest' => false,
        ]);
    }

    public function test_正しいメールアドレスとパスワードでログインできる(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'taro@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $this->user->id,
                    'name' => '山田太郎',
                    'email' => 'taro@example.com',
                    'is_guest' => false,
                ],
            ]);
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_パスワードが違えば422を返しログインしない(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'taro@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => self::FAILED_MESSAGE]);
        $this->assertGuest();
    }

    public function test_未登録のメールアドレスでもパスワード違いと同じ422を返す(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'unknown@example.com',
            'password' => 'password123',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => self::FAILED_MESSAGE]);
        $this->assertGuest();
    }

    public function test_必須項目が空なら422を返す(): void
    {
        $response = $this->postJson('/api/v1/auth/login', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_メールアドレスの形式が正しくなければ422を返す(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'not-an-email',
            'password' => 'password123',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
        $this->assertGuest();
    }
}
