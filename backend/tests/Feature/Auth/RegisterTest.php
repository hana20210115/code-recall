<?php

namespace Tests\Feature\Auth;

use App\Actions\SeedPresetCardsAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * プリセットカードの件数（database/data/preset_cards.json）
     */
    const PRESET_COUNT = 12;

    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum は「フロントエンド（許可したドメイン）からのリクエスト」にだけセッションを使わせる。
        // 許可ドメイン（config/sanctum.php の stateful。例：localhost:5173）の先頭を Referer に付けて、SPA からのリクエストとして送る。
        $frontendDomain = config('sanctum.stateful')[0];
        $this->withHeader('Referer', 'http://'.$frontendDomain);
    }

    /**
     * 正しい入力値（各テストで一部だけ書き換えて使う）
     *
     * @return array<string, string>
     */
    private function validInput(): array
    {
        return [
            'name' => '山田太郎',
            'email' => 'taro@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }

    public function test_新規登録するとユーザーが作られてログイン状態になる(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->validInput());

        $user = User::where('email', 'taro@example.com')->firstOrFail();

        $response->assertCreated()
            ->assertExactJson([
                'data' => [
                    'id' => $user->id,
                    'name' => '山田太郎',
                    'email' => 'taro@example.com',
                    'is_guest' => false,
                ],
            ]);

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->is_guest);
        // パスワードは入力値そのままではなく、ハッシュ化して保存されている
        $this->assertNotSame('password123', $user->password);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_新規登録すると初期プリセット12件が入り_今日の復習は0件になる(): void
    {
        $this->postJson('/api/v1/auth/register', $this->validInput())->assertCreated();

        $user = User::where('email', 'taro@example.com')->firstOrFail();

        $this->assertSame(self::PRESET_COUNT, $user->cards()->count());
        // 次回復習日が「今」以前のカード（＝今日の復習）は1件もない
        $this->assertSame(0, $user->cards()->where('next_review_at', '<=', now())->count());
    }

    public function test_プリセット投入に失敗したらユーザーも作られない(): void
    {
        // プリセット投入を、わざと例外を投げる偽物に差し替える
        $this->mock(SeedPresetCardsAction::class, function ($mock) {
            $mock->shouldReceive('execute')->andThrow(new RuntimeException('プリセット投入失敗'));
        });

        $response = $this->postJson('/api/v1/auth/register', $this->validInput());

        $response->assertServerError();
        // トランザクションが巻き戻され、ユーザーは残っていない
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_必須項目が空なら422を返す(): void
    {
        $response = $this->postJson('/api/v1/auth/register', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_パスワード確認が一致しなければ422を返す(): void
    {
        $input = $this->validInput();
        $input['password_confirmation'] = 'different123';

        $response = $this->postJson('/api/v1/auth/register', $input);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_パスワード確認が送られていなければ422を返す(): void
    {
        $input = $this->validInput();
        unset($input['password_confirmation']);

        $response = $this->postJson('/api/v1/auth/register', $input);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_パスワードが7文字なら422を返す(): void
    {
        $input = $this->validInput();
        $input['password'] = 'pass123';
        $input['password_confirmation'] = 'pass123';

        $response = $this->postJson('/api/v1/auth/register', $input);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_登録済みのメールアドレスなら422を返す(): void
    {
        User::factory()->create(['email' => 'taro@example.com']);

        $response = $this->postJson('/api/v1/auth/register', $this->validInput());

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_名前が100文字なら登録できる(): void
    {
        $input = $this->validInput();
        $input['name'] = Str::repeat('あ', 100);

        $response = $this->postJson('/api/v1/auth/register', $input);

        $response->assertCreated();
    }

    public function test_名前が101文字なら422を返す(): void
    {
        $input = $this->validInput();
        $input['name'] = Str::repeat('あ', 101);

        $response = $this->postJson('/api/v1/auth/register', $input);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }
}
