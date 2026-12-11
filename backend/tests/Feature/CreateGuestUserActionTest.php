<?php

namespace Tests\Feature;

use App\Actions\CreateGuestUserAction;
use App\Models\Card;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateGuestUserActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 日時を正確に比べられるよう、テスト中の時刻を秒単位で固定する（DB の TIMESTAMP は秒まで）
        $this->freezeSecond();
    }

    public function test_ゲストユーザーが設計書どおりに作られる(): void
    {
        $guest = app(CreateGuestUserAction::class)->execute();

        $this->assertTrue($guest->exists);
        $this->assertTrue($guest->fresh()->is_guest);
        $this->assertSame('ゲストユーザー', $guest->name);
        $this->assertMatchesRegularExpression(
            '/^guest-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}@example\.com$/',
            $guest->email
        );
        $this->assertTrue(Hash::isHashed($guest->fresh()->password));
    }

    public function test_プリセット12件が入り3件が期限切れになる(): void
    {
        $guest = app(CreateGuestUserAction::class)->execute();

        $this->assertSame(12, $guest->cards()->count());
        $this->assertSame(3, $guest->cards()->where('next_review_at', '<=', now())->count());
        $this->assertSame(8, $guest->tags()->count());
    }

    public function test_呼ぶたびに別のゲストになる(): void
    {
        $guestA = app(CreateGuestUserAction::class)->execute();
        $guestB = app(CreateGuestUserAction::class)->execute();

        $this->assertNotSame($guestA->id, $guestB->id);
        $this->assertNotSame($guestA->email, $guestB->email);
        $this->assertSame(2, User::where('is_guest', true)->count());

        // それぞれが自分専用の12件を持ち、互いのカードが混ざらない
        $this->assertSame(12, Card::where('user_id', $guestA->id)->count());
        $this->assertSame(12, Card::where('user_id', $guestB->id)->count());
        $this->assertSame(24, Card::count());
    }

    public function test_通常ユーザーには影響しない(): void
    {
        $normalUser = User::factory()->create();
        Card::factory()->count(2)->for($normalUser)->create();

        app(CreateGuestUserAction::class)->execute();

        $this->assertFalse($normalUser->fresh()->is_guest);
        $this->assertSame(2, $normalUser->cards()->count());
    }

    public function test_database_seederはユーザーを作らない(): void
    {
        $this->seed();

        $this->assertSame(0, User::count());
        $this->assertNull(User::where('email', 'test@example.com')->first());
    }
}
