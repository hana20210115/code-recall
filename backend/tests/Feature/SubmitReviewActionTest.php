<?php

namespace Tests\Feature;

use App\Actions\SubmitReviewAction;
use App\Models\AiUsageLog;
use App\Models\Card;
use App\Models\ReviewLog;
use App\Models\User;
use App\Services\AiRateLimiterService;
use App\Services\GeminiClientInterface;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Tests\TestCase;
use Throwable;

/**
 * SubmitReviewAction のテスト。Gemini は偽物（モック）に差し替え、本物へは通信しない（CLAUDE.md §4）。
 */
class SubmitReviewActionTest extends TestCase
{
    use RefreshDatabase;

    const ANSWER = '関連データをまとめて先に読み込む';

    const FEEDBACK = '的確です！';

    protected function setUp(): void
    {
        parent::setUp();

        // 万一本物の Gemini へ通信しようとしたら、テストを失敗させる（安全装置）
        Http::preventStrayRequests();

        // 次回復習日を正確に比べられるよう、現在時刻を固定する
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Tokyo'));
    }

    // ---------------------------------------------------------------
    // 正常系
    // ---------------------------------------------------------------

    public function test_perfectならステージが上がり_履歴と利用記録が1件ずつ残る(): void
    {
        $user = User::factory()->create(['is_guest' => true]);
        $card = $this->createDueCard($user, stage: 1);
        $this->mockGrade('perfect');

        $result = $this->submit($user, $card, 'code_to_explain');

        // Stage 1 で perfect なら Stage 2・次回は7日後
        $card->refresh();
        $this->assertSame(2, $card->review_stage);
        $this->assertTrue($card->next_review_at->equalTo(now()->addDays(7)));
        $this->assertTrue($card->last_reviewed_at->equalTo(now()));

        $reviewLog = ReviewLog::sole();
        $this->assertSame($user->id, $reviewLog->user_id);
        $this->assertSame($card->id, $reviewLog->card_id);
        $this->assertSame('code_to_explain', $reviewLog->question_mode);
        $this->assertSame(self::ANSWER, $reviewLog->user_answer);
        $this->assertSame('perfect', $reviewLog->ai_rating);
        $this->assertSame(self::FEEDBACK, $reviewLog->ai_feedback);
        $this->assertSame(1, $reviewLog->stage_before);
        $this->assertSame(2, $reviewLog->stage_after);
        $this->assertTrue($reviewLog->reviewed_at->equalTo(now()));

        $usageLog = AiUsageLog::sole();
        $this->assertSame($user->id, $usageLog->user_id);
        $this->assertSame('grade', $usageLog->action_type);

        // 戻り値には、更新後のカードが付いている
        $this->assertTrue($result->is($reviewLog));
        $this->assertTrue($result->relationLoaded('card'));
        $this->assertSame(2, $result->card->review_stage);
    }

    public function test_partialはステージを維持し_forgotはステージ0に戻る(): void
    {
        $user = User::factory()->create();

        // [評価, 採点後のステージ, 次回復習までの日数]（どちらも Stage 3 から始める）
        $cases = [
            ['partial', 3, 14],
            ['forgot', 0, 1],
        ];

        foreach ($cases as [$rating, $expectedStage, $expectedDays]) {
            $card = $this->createDueCard($user, stage: 3);
            $this->mockGrade($rating);

            $result = $this->submit($user, $card);

            $card->refresh();
            $this->assertSame($expectedStage, $card->review_stage);
            $this->assertTrue($card->next_review_at->equalTo(now()->addDays($expectedDays)));
            $this->assertSame(3, $result->stage_before);
            $this->assertSame($expectedStage, $result->stage_after);
        }
    }

    public function test_コードなしのカードでも用語モードなら採点できる(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user, code: null);
        $this->mockGrade('perfect');

        $this->submit($user, $card);

        $this->assertSame('term_to_explain', ReviewLog::sole()->question_mode);
    }

    public function test_geminiは_回数を記録したあと_トランザクションの外で呼ばれる(): void
    {
        $user = User::factory()->create(['is_guest' => true]);
        $card = $this->createDueCard($user);
        // RefreshDatabase がテスト全体を1つのトランザクションで包むため、0 ではなく「始める前の深さ」と比べる
        $levelBefore = DB::transactionLevel();
        $usageCountInGemini = null;
        $levelInGemini = null;
        $this->mockGrade('perfect', function () use (&$usageCountInGemini, &$levelInGemini) {
            $usageCountInGemini = AiUsageLog::count();
            $levelInGemini = DB::transactionLevel();
        });

        $this->submit($user, $card);

        $this->assertSame(1, $usageCountInGemini);
        $this->assertSame($levelBefore, $levelInGemini);
    }

    // ---------------------------------------------------------------
    // 採点する前に断るケース
    // ---------------------------------------------------------------

    public function test_期限前なら422になり_回数は減らず_geminiも呼ばれない(): void
    {
        $user = User::factory()->create(['is_guest' => true]);
        $card = Card::factory()->for($user)->create(['next_review_at' => now()->addSecond()]);
        $this->mockGeminiNeverCalled();

        $exception = $this->catchException(ValidationException::class, fn () => $this->submit($user, $card));

        $this->assertSame(['card' => [SubmitReviewAction::NOT_DUE_MESSAGE]], $exception->errors());
        $this->assertSame(0, AiUsageLog::count());
        $this->assertSame(0, ReviewLog::count());
    }

    public function test_コードなしにコード読解なら422になり_回数は減らず_geminiも呼ばれない(): void
    {
        $user = User::factory()->create(['is_guest' => true]);
        $this->mockGeminiNeverCalled();

        foreach ([null, "  \n "] as $emptyCode) {
            $card = $this->createDueCard($user, code: $emptyCode);

            $exception = $this->catchException(
                ValidationException::class,
                fn () => $this->submit($user, $card, 'code_to_explain'),
            );

            $this->assertSame(['question_mode' => [SubmitReviewAction::NO_CODE_MESSAGE]], $exception->errors());
        }

        $this->assertSame(0, AiUsageLog::count());
        $this->assertSame(0, ReviewLog::count());
    }

    public function test_ゲストが上限に達していれば429になり_geminiは呼ばれない(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        for ($i = 0; $i < AiRateLimiterService::GUEST_DAILY_LIMIT; $i++) {
            $guest->aiUsageLogs()->create(['action_type' => 'grade']);
        }
        $card = $this->createDueCard($guest);
        $this->mockGeminiNeverCalled();

        // 503 に変わらず、429 の例外のまま届くことを確かめる
        $exception = $this->catchException(ThrottleRequestsException::class, fn () => $this->submit($guest, $card));

        $this->assertSame(AiRateLimiterService::GUEST_LIMIT_MESSAGE, $exception->getMessage());
        $this->assertSame(0, ReviewLog::count());
    }

    // ---------------------------------------------------------------
    // 途中で失敗するケース
    // ---------------------------------------------------------------

    public function test_geminiが失敗すると503になり_回数だけ減って原因がログに残る(): void
    {
        Exceptions::fake();
        $user = User::factory()->create(['is_guest' => true]);
        $card = $this->createDueCard($user, stage: 2);
        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) {
            $mock->shouldReceive('gradeAnswer')->once()->andThrow(new RuntimeException('Gemini API が 500 を返しました'));
        });

        $exception = $this->catchException(ServiceUnavailableHttpException::class, fn () => $this->submit($user, $card));

        $this->assertSame(503, $exception->getStatusCode());
        $this->assertSame(SubmitReviewAction::GRADE_FAILED_MESSAGE, $exception->getMessage());
        Exceptions::assertReported(function (RuntimeException $reported) {
            return $reported->getMessage() === 'Gemini API が 500 を返しました';
        });

        $this->assertCardUnchanged($card);
        $this->assertSame(0, ReviewLog::count());
        $this->assertSame(1, AiUsageLog::count());
    }

    public function test_採点中に別の回答が先に保存されると422になり_二重に進まない(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user, stage: 0);
        // Gemini を待っている間に、もう1件の回答が Stage 1・3日後で保存された状況を作る
        $this->mockGrade('perfect', function () use ($card) {
            Card::whereKey($card->id)->update(['review_stage' => 1, 'next_review_at' => now()->addDays(3)]);
        });

        $exception = $this->catchException(ValidationException::class, fn () => $this->submit($user, $card));

        $this->assertSame(['card' => [SubmitReviewAction::NOT_DUE_MESSAGE]], $exception->errors());
        $card->refresh();
        $this->assertSame(1, $card->review_stage);
        $this->assertTrue($card->next_review_at->equalTo(now()->addDays(3)));
        $this->assertSame(0, ReviewLog::count());
        // Gemini を呼んだあとなので、回数は戻らない
        $this->assertSame(1, AiUsageLog::count());
    }

    public function test_採点中にカードが削除されると404になる(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user);
        $this->mockGrade('perfect', function () use ($card) {
            Card::whereKey($card->id)->delete();
        });

        // ModelNotFoundException は、API では Laravel が 404 に変える
        $this->catchException(ModelNotFoundException::class, fn () => $this->submit($user, $card));

        $this->assertSame(0, ReviewLog::count());
    }

    public function test_履歴の保存に失敗すると_カードの更新も取り消される(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user, stage: 2);
        $this->mockGrade('perfect');
        // カードを更新したあと、履歴を保存する直前でわざと失敗させる
        ReviewLog::creating(function () {
            throw new RuntimeException('保存に失敗');
        });

        // Gemini の失敗ではないので、503 には変わらず元の例外のまま届く
        $exception = $this->catchException(RuntimeException::class, fn () => $this->submit($user, $card));

        $this->assertSame('保存に失敗', $exception->getMessage());
        $this->assertCardUnchanged($card);
        $this->assertSame(0, ReviewLog::count());
    }

    private function submit(User $user, Card $card, string $questionMode = 'term_to_explain'): ReviewLog
    {
        return app(SubmitReviewAction::class)->execute($user, $card, $questionMode, self::ANSWER);
    }

    /**
     * 復習期限が来ているカードを1枚作る
     */
    private function createDueCard(User $user, int $stage = 0, ?string $code = 'echo 1;'): Card
    {
        return Card::factory()->for($user)->due()->create([
            'review_stage' => $stage,
            'code_example' => $code,
        ]);
    }

    /**
     * 決まった評価を返す偽物の Gemini に差し替える
     *
     * @param  Closure|null  $whileGrading  採点結果を返す直前に動かす処理（採点中に起きた出来事の再現に使う）
     */
    private function mockGrade(string $rating, ?Closure $whileGrading = null): void
    {
        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) use ($rating, $whileGrading) {
            $mock->shouldReceive('gradeAnswer')->once()->andReturnUsing(function () use ($rating, $whileGrading) {
                if ($whileGrading !== null) {
                    $whileGrading();
                }

                return ['ai_rating' => $rating, 'ai_feedback' => self::FEEDBACK];
            });
        });
    }

    private function mockGeminiNeverCalled(): void
    {
        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('gradeAnswer');
        });
    }

    /**
     * 処理を動かし、投げられた例外を返す（例外のあとに DB の中身も確かめたいので expectException は使わない）
     *
     * @template T of Throwable
     *
     * @param  class-string<T>  $expectedClass
     * @return T
     */
    private function catchException(string $expectedClass, Closure $callback): Throwable
    {
        $caught = null;
        try {
            $callback();
        } catch (Throwable $exception) {
            $caught = $exception;
        }

        $this->assertInstanceOf($expectedClass, $caught);

        return $caught;
    }

    /**
     * DB のカードの忘却曲線の状態が、渡したモデルの値（採点前）から変わっていないことを確かめる
     */
    private function assertCardUnchanged(Card $card): void
    {
        $fresh = $card->fresh();
        $this->assertSame($card->review_stage, $fresh->review_stage);
        $this->assertTrue($fresh->next_review_at->equalTo($card->next_review_at));
        $this->assertNull($fresh->last_reviewed_at);
    }
}
