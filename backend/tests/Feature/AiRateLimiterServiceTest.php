<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\AiRateLimiterService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use InvalidArgumentException;
use Tests\TestCase;

class AiRateLimiterServiceTest extends TestCase
{
    use RefreshDatabase;

    private AiRateLimiterService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new AiRateLimiterService;

        // 日本時間 2026-12-18 10:00（UTC では 2026-12-18 01:00）に固定する
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Tokyo'));
    }

    public function test_ゲストは1日3回まで使え_4回目は429になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $this->service->consume($guest, 'generate');
        $this->service->consume($guest, 'grade');
        $this->service->consume($guest, 'generate');

        $exception = $this->catchThrottleException(function () use ($guest) {
            $this->service->consume($guest, 'grade');
        });

        $this->assertSame(429, $exception->getStatusCode());
        $this->assertSame(AiRateLimiterService::GUEST_LIMIT_MESSAGE, $exception->getMessage());
        // 429 になった4回目は記録しない
        $this->assertSame(3, $guest->aiUsageLogs()->count());
    }

    public function test_全ゲスト合計は1日100回まで使え_101回目は429になる(): void
    {
        // 他のゲストたちが今日すでに合計99回使った状態を作る
        $otherGuest = User::factory()->create(['is_guest' => true]);
        $this->createUsageLogs($otherGuest, 99);

        // 100回目：まだ使える
        $guestA = User::factory()->create(['is_guest' => true]);
        $this->service->consume($guestA, 'generate');

        // 101回目：本人はまだ0回だが、全体の上限で 429 になる
        $guestB = User::factory()->create(['is_guest' => true]);
        $exception = $this->catchThrottleException(function () use ($guestB) {
            $this->service->consume($guestB, 'generate');
        });

        $this->assertSame(429, $exception->getStatusCode());
        $this->assertSame(AiRateLimiterService::ALL_GUESTS_LIMIT_MESSAGE, $exception->getMessage());
        $this->assertSame(100, AiUsageLog::count());
    }

    public function test_通常ユーザーは何回でも使え_記録は残る(): void
    {
        $user = User::factory()->create(['is_guest' => false]);

        for ($i = 0; $i < 5; $i++) {
            $this->service->consume($user, 'generate');
        }

        $this->assertSame(5, $user->aiUsageLogs()->count());
    }

    public function test_通常ユーザーの記録は全ゲスト合計に数えない(): void
    {
        $user = User::factory()->create(['is_guest' => false]);
        $this->createUsageLogs($user, 100);
        $guest = User::factory()->create(['is_guest' => true]);

        $this->service->consume($guest, 'generate');

        $this->assertSame(1, $guest->aiUsageLogs()->count());
    }

    public function test_他のゲストの記録は本人の回数に数えない(): void
    {
        $otherGuest = User::factory()->create(['is_guest' => true]);
        $this->createUsageLogs($otherGuest, 3);
        $guest = User::factory()->create(['is_guest' => true]);

        $this->service->consume($guest, 'generate');
        $this->service->consume($guest, 'generate');
        $this->service->consume($guest, 'generate');

        $this->assertSame(3, $guest->aiUsageLogs()->count());
    }

    public function test_日本時間0時になると回数が戻る(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        // 日本時間 12/18 23:59:59（UTC では 12/18 14:59:59）に3回使う
        $this->travelTo(CarbonImmutable::parse('2026-12-18 23:59:59', 'Asia/Tokyo'));
        $this->createUsageLogs($guest, 3);
        $this->catchThrottleException(function () use ($guest) {
            $this->service->consume($guest, 'generate');
        });

        // 日本時間 12/19 0:00:00（UTC ではまだ 12/18 15:00:00）になると、また使える
        $this->travelTo(CarbonImmutable::parse('2026-12-19 00:00:00', 'Asia/Tokyo'));
        $this->service->consume($guest, 'generate');

        $this->assertSame(4, $guest->aiUsageLogs()->count());
    }

    public function test_日本時間0時ちょうどの記録は今日の回数に含める(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        // 日本時間 0:00:00 ちょうどに3回使う
        $this->travelTo(CarbonImmutable::parse('2026-12-19 00:00:00', 'Asia/Tokyo'));
        $this->createUsageLogs($guest, 3);

        $this->catchThrottleException(function () use ($guest) {
            $this->service->consume($guest, 'generate');
        });
        $this->assertSame(0, $this->service->remainingCount($guest));
    }

    public function test_retry_afterには日本時間0時までの秒数が入る(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-18 23:00:00', 'Asia/Tokyo'));
        $this->createUsageLogs($guest, 3);

        $exception = $this->catchThrottleException(function () use ($guest) {
            $this->service->consume($guest, 'generate');
        });

        // 日本時間 23:00 → 翌 0:00 まで1時間 = 3600秒
        $this->assertSame(3600, $exception->getHeaders()['Retry-After']);
    }

    public function test_action_typeが不正なら例外を投げる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $this->expectException(InvalidArgumentException::class);

        $this->service->consume($guest, 'translate');
    }

    public function test_残り回数は本人の残りと全ゲスト合計の残りの少ない方になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        // 新しいゲストは3回
        $this->assertSame(3, $this->service->remainingCount($guest));

        // 1回使うと2回
        $this->service->consume($guest, 'generate');
        $this->assertSame(2, $this->service->remainingCount($guest));

        // 全ゲスト合計が98回（本人の1回を含む）になると、全体の残り2回のほうが少ないので2回
        $newGuest = User::factory()->create(['is_guest' => true]);
        $otherGuest = User::factory()->create(['is_guest' => true]);
        $this->createUsageLogs($otherGuest, 97);
        $this->assertSame(2, $this->service->remainingCount($newGuest));

        // 本人が使い切ると0回
        $this->createUsageLogs($guest, 2);
        $this->assertSame(0, $this->service->remainingCount($guest));
    }

    public function test_通常ユーザーの残り回数はnullになる(): void
    {
        $user = User::factory()->create(['is_guest' => false]);

        $this->assertNull($this->service->remainingCount($user));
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

    /**
     * 処理を実行し、投げられた 429 の例外を返す（投げられなければテスト失敗）
     */
    private function catchThrottleException(callable $callback): ThrottleRequestsException
    {
        try {
            $callback();
        } catch (ThrottleRequestsException $exception) {
            return $exception;
        }

        $this->fail('ThrottleRequestsException が投げられませんでした');
    }
}
