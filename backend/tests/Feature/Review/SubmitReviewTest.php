<?php

namespace Tests\Feature\Review;

use App\Actions\SubmitReviewAction;
use App\Http\Requests\Review\SubmitReviewRequest;
use App\Models\AiUsageLog;
use App\Models\Card;
use App\Models\ReviewLog;
use App\Models\User;
use App\Services\AiRateLimiterService;
use App\Services\GeminiClientInterface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * POST /api/v1/reviews/{card}/submit のテスト。
 *
 * Gemini は偽物（モック）に差し替え、本物へは通信しない（CLAUDE.md §4）。
 * 採点中の削除や二重送信は SubmitReviewActionTest で確かめている。
 */
class SubmitReviewTest extends TestCase
{
    use RefreshDatabase;

    const FEEDBACK = '的確です！';

    protected function setUp(): void
    {
        parent::setUp();

        // 万一本物の Gemini へ通信しようとしたら、テストを失敗させる（安全装置）
        Http::preventStrayRequests();

        // 「今日」の回数と次回復習日を正確に確かめるため、日付の変わり目にかからない時刻に固定する
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Tokyo'));
    }

    // ---------------------------------------------------------------
    // 正常系
    // ---------------------------------------------------------------

    public function test_回答すると採点結果と正解が返り_ステージが更新される(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user);
        $this->mockGeminiPerfect(times: 1);

        $response = $this->actingAs($user)->postJson($this->url($card), $this->payload());

        // Stage 0 で perfect なら Stage 1・次回は3日後（日時は UTC で返る）
        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'ai_rating' => 'perfect',
                    'ai_feedback' => self::FEEDBACK,
                    'stage_before' => 0,
                    'stage_after' => 1,
                    'next_review_at' => '2026-12-21T01:00:00+00:00',
                    'card' => [
                        'id' => $card->id,
                        'term' => $card->term,
                        'plain_summary' => $card->plain_summary,
                        'usage_context' => $card->usage_context,
                        'pitfall' => $card->pitfall,
                        'category' => $card->category,
                        'code_example' => $card->code_example,
                        'code_explanation' => $card->code_explanation,
                        'review_stage' => 1,
                        'next_review_at' => '2026-12-21T01:00:00+00:00',
                        'last_reviewed_at' => '2026-12-18T01:00:00+00:00',
                        'created_at' => '2026-12-18T01:00:00+00:00',
                        'updated_at' => '2026-12-18T01:00:00+00:00',
                    ],
                ],
            ]);

        $this->assertSame(1, $card->fresh()->review_stage);
        $this->assertSame($card->id, ReviewLog::sole()->card_id);
    }

    // ---------------------------------------------------------------
    // 422
    // ---------------------------------------------------------------

    public function test_入力が不正なら422になり回数は減らない(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $card = $this->createDueCard($guest);
        $this->mockGeminiNeverCalled();

        // [送る内容, エラーになる項目]
        $cases = [
            [['user_answer' => '回答'], 'question_mode'],
            [['question_mode' => 'random', 'user_answer' => '回答'], 'question_mode'],
            [['question_mode' => 'term_to_explain'], 'user_answer'],
            [['question_mode' => 'term_to_explain', 'user_answer' => '   '], 'user_answer'],
        ];

        foreach ($cases as [$payload, $errorField]) {
            $this->actingAs($guest)->postJson($this->url($card), $payload)
                ->assertStatus(422)
                ->assertOnlyJsonValidationErrors($errorField);
        }

        $this->assertSame(0, AiUsageLog::count());
    }

    public function test_回答は2000文字なら受け付け_2001文字なら422になる(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user);
        $this->mockGeminiPerfect(times: 1);
        $maxLength = SubmitReviewRequest::MAX_USER_ANSWER_LENGTH;

        // 日本語（1文字が複数バイト）でも、バイト数ではなく文字数で数えることを確かめる
        $this->actingAs($user)->postJson($this->url($card), $this->payload(answer: str_repeat('あ', $maxLength + 1)))
            ->assertStatus(422)
            ->assertJsonValidationErrors('user_answer');

        $this->actingAs($user)->postJson($this->url($card), $this->payload(answer: str_repeat('あ', $maxLength)))
            ->assertOk();
    }

    public function test_期限前のカードは422になる(): void
    {
        $user = User::factory()->create();
        // Factory の初期値は「次回は1日後」なので期限前
        $card = Card::factory()->for($user)->create();
        $this->mockGeminiNeverCalled();

        $this->actingAs($user)->postJson($this->url($card), $this->payload())
            ->assertStatus(422)
            ->assertExactJson([
                'message' => SubmitReviewAction::NOT_DUE_MESSAGE,
                'errors' => ['card' => [SubmitReviewAction::NOT_DUE_MESSAGE]],
            ]);
    }

    public function test_コードなしのカードにコード読解で回答すると422になる(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user, code: null);
        $this->mockGeminiNeverCalled();

        $this->actingAs($user)->postJson($this->url($card), $this->payload(mode: 'code_to_explain'))
            ->assertStatus(422)
            ->assertExactJson([
                'message' => SubmitReviewAction::NO_CODE_MESSAGE,
                'errors' => ['question_mode' => [SubmitReviewAction::NO_CODE_MESSAGE]],
            ]);
    }

    // ---------------------------------------------------------------
    // ゲストの回数制限（429）と採点の失敗（503）
    // ---------------------------------------------------------------

    public function test_ゲスト本人の4回目は429になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $this->mockGeminiPerfect(times: AiRateLimiterService::GUEST_DAILY_LIMIT);

        // 一度回答したカードは期限前（422）になるので、毎回別のカードを使う
        for ($i = 0; $i < AiRateLimiterService::GUEST_DAILY_LIMIT; $i++) {
            $this->actingAs($guest)->postJson($this->url($this->createDueCard($guest)), $this->payload())
                ->assertOk();
        }

        $fourthCard = $this->createDueCard($guest);
        $this->actingAs($guest)->postJson($this->url($fourthCard), $this->payload())
            ->assertStatus(429)
            // 開発中（APP_DEBUG=true）は例外の詳細も付くので、message の値だけを確かめる
            ->assertJsonPath('message', AiRateLimiterService::GUEST_LIMIT_MESSAGE)
            ->assertHeader('Retry-After');

        $this->assertSame(3, ReviewLog::count());
        $this->assertNull($fourthCard->fresh()->last_reviewed_at);
    }

    public function test_全ゲスト合計101回目は429になる(): void
    {
        // 他のゲストが今日すでに合計100回使った状態を作る
        $otherGuest = User::factory()->create(['is_guest' => true]);
        for ($i = 0; $i < AiRateLimiterService::ALL_GUESTS_DAILY_LIMIT; $i++) {
            $otherGuest->aiUsageLogs()->create(['action_type' => 'grade']);
        }
        $this->mockGeminiNeverCalled();

        // 本人はまだ0回だが、全体の上限で 429 になる
        $guest = User::factory()->create(['is_guest' => true]);
        $this->actingAs($guest)->postJson($this->url($this->createDueCard($guest)), $this->payload())
            ->assertStatus(429)
            // 開発中（APP_DEBUG=true）は例外の詳細も付くので、message の値だけを確かめる
            ->assertJsonPath('message', AiRateLimiterService::ALL_GUESTS_LIMIT_MESSAGE)
            ->assertHeader('Retry-After');

        $this->assertSame(0, ReviewLog::count());
    }

    public function test_geminiが失敗すると503と決まったメッセージになる(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user);
        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) {
            $mock->shouldReceive('gradeAnswer')->once()->andThrow(new RuntimeException('Gemini API が 500 を返しました'));
        });

        $this->actingAs($user)->postJson($this->url($card), $this->payload())
            ->assertStatus(503)
            ->assertJsonPath('message', SubmitReviewAction::GRADE_FAILED_MESSAGE);

        $this->assertNull($card->fresh()->last_reviewed_at);
        $this->assertSame(0, ReviewLog::count());
    }

    // ---------------------------------------------------------------
    // 認可・認証
    // ---------------------------------------------------------------

    public function test_他人のカードは403になり_カードも回数も変わらない(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $othersCard = $this->createDueCard(User::factory()->create());
        $this->mockGeminiNeverCalled();

        $this->actingAs($guest)->postJson($this->url($othersCard), $this->payload())
            ->assertForbidden();

        $this->assertNull($othersCard->fresh()->last_reviewed_at);
        $this->assertSame(0, AiUsageLog::count());
        $this->assertSame(0, ReviewLog::count());
    }

    public function test_存在しないカードは404になる(): void
    {
        $user = User::factory()->create();
        $this->mockGeminiNeverCalled();

        $this->actingAs($user)->postJson('/api/v1/reviews/999999/submit', $this->payload())
            ->assertNotFound();
    }

    public function test_未ログインなら401になる(): void
    {
        $card = $this->createDueCard(User::factory()->create());
        $this->mockGeminiNeverCalled();

        $this->postJson($this->url($card), $this->payload())
            ->assertUnauthorized();
    }

    private function url(Card $card): string
    {
        return "/api/v1/reviews/{$card->id}/submit";
    }

    /**
     * @return array<string, string>
     */
    private function payload(string $mode = 'term_to_explain', string $answer = '自分の言葉での説明'): array
    {
        return ['question_mode' => $mode, 'user_answer' => $answer];
    }

    /**
     * 復習期限が来ている Stage 0 のカードを1枚作る
     */
    private function createDueCard(User $user, ?string $code = 'echo 1;'): Card
    {
        return Card::factory()->for($user)->due()->create(['code_example' => $code]);
    }

    /**
     * いつも perfect を返す偽物の Gemini に差し替える（ちょうど $times 回呼ばれることも確かめる）
     */
    private function mockGeminiPerfect(int $times): void
    {
        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) use ($times) {
            $mock->shouldReceive('gradeAnswer')
                ->times($times)
                ->andReturn(['ai_rating' => 'perfect', 'ai_feedback' => self::FEEDBACK]);
        });
    }

    private function mockGeminiNeverCalled(): void
    {
        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('gradeAnswer');
        });
    }
}
