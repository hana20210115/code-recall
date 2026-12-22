<?php

namespace Tests\Feature;

use App\Actions\StartCardDraftGenerationAction;
use App\Jobs\GenerateCardDraftJob;
use App\Models\AiGenerationJob;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\AiRateLimiterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * StartCardDraftGenerationAction のテスト。
 *
 * Queue::fake() で、Job を実際には動かさず「並べられたか」だけを記録する（Gemini も呼ばれない）。
 */
class StartCardDraftGenerationActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * テストで使う入力文
     */
    const INPUT_TEXT = 'Laravel の __invoke について';

    private StartCardDraftGenerationAction $action;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        // コンストラクタの AiRateLimiterService は、Laravel に自動で入れてもらう
        $this->action = $this->app->make(StartCardDraftGenerationAction::class);
    }

    public function test_ゲストが依頼するとpendingの記録が作られ_jobが1件並ぶ(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $record = $this->action->execute($guest, self::INPUT_TEXT);

        // 返ってきた記録と、DB に保存された記録
        $this->assertSame('pending', $record->status);
        $this->assertDatabaseHas('ai_generation_jobs', [
            'id' => $record->id,
            'user_id' => $guest->id,
            'input_text' => self::INPUT_TEXT,
            'status' => 'pending',
        ]);

        // AI の利用回数が generate として1回数えられている
        $this->assertSame(1, $guest->aiUsageLogs()->where('action_type', 'generate')->count());

        // その記録を持った Job が、ちょうど1回並んでいる
        Queue::assertPushed(GenerateCardDraftJob::class, 1);
        Queue::assertPushed(GenerateCardDraftJob::class, function (GenerateCardDraftJob $job) use ($record) {
            return $job->aiGenerationJob->is($record);
        });
    }

    public function test_ゲスト本人の4回目は429になり_記録も_jobも増えない(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $this->action->execute($guest, self::INPUT_TEXT);
        $this->action->execute($guest, self::INPUT_TEXT);
        $this->action->execute($guest, self::INPUT_TEXT);

        $exception = $this->catchThrottleException(function () use ($guest) {
            $this->action->execute($guest, self::INPUT_TEXT);
        });

        $this->assertSame(429, $exception->getStatusCode());
        $this->assertSame(AiRateLimiterService::GUEST_LIMIT_MESSAGE, $exception->getMessage());
        // 4回目の分は、記録・回数・Job のどれも増えていない
        $this->assertSame(3, AiGenerationJob::count());
        $this->assertSame(3, AiUsageLog::count());
        Queue::assertPushed(GenerateCardDraftJob::class, 3);
    }

    public function test_全ゲスト合計100回のあとは429になり_記録も_jobも増えない(): void
    {
        // 他のゲストが今日すでに合計100回使った状態を作る
        $otherGuest = User::factory()->create(['is_guest' => true]);
        for ($i = 0; $i < AiRateLimiterService::ALL_GUESTS_DAILY_LIMIT; $i++) {
            $otherGuest->aiUsageLogs()->create(['action_type' => 'generate']);
        }

        // 本人はまだ0回だが、全体の上限で 429 になる
        $guest = User::factory()->create(['is_guest' => true]);
        $exception = $this->catchThrottleException(function () use ($guest) {
            $this->action->execute($guest, self::INPUT_TEXT);
        });

        $this->assertSame(429, $exception->getStatusCode());
        $this->assertSame(AiRateLimiterService::ALL_GUESTS_LIMIT_MESSAGE, $exception->getMessage());
        $this->assertSame(0, AiGenerationJob::count());
        $this->assertSame(100, AiUsageLog::count());
        Queue::assertNothingPushed();
    }

    public function test_通常ユーザーは4回目以降も依頼できる(): void
    {
        $user = User::factory()->create(['is_guest' => false]);

        for ($i = 0; $i < 4; $i++) {
            $this->action->execute($user, self::INPUT_TEXT);
        }

        $this->assertSame(4, $user->aiGenerationJobs()->count());
        // 回数制限はないが、利用の記録は残る
        $this->assertSame(4, $user->aiUsageLogs()->count());
        Queue::assertPushed(GenerateCardDraftJob::class, 4);
    }

    public function test_記録の作成に失敗したら回数も戻り_jobも並ばない(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        // このテストの中だけ、ジョブの記録が保存される直前に失敗させる
        AiGenerationJob::creating(function () {
            throw new RuntimeException('記録の保存に失敗しました');
        });

        $thrown = null;
        try {
            $this->action->execute($guest, self::INPUT_TEXT);
        } catch (RuntimeException $exception) {
            $thrown = $exception;
        }
        $this->assertNotNull($thrown);

        // 先に保存した回数の記録も、トランザクションで一緒に取り消されている
        $this->assertSame(0, AiUsageLog::count());
        $this->assertSame(0, AiGenerationJob::count());
        Queue::assertNothingPushed();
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

        $this->fail('ThrottleRequestsException（429）が投げられませんでした');
    }
}
