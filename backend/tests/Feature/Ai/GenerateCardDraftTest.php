<?php

namespace Tests\Feature\Ai;

use App\Http\Requests\Ai\GenerateCardDraftRequest;
use App\Jobs\GenerateCardDraftJob;
use App\Models\AiGenerationJob;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\AiRateLimiterService;
use App\Services\GeminiClientInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * POST /api/v1/ai/cards/generate のテスト。
 *
 * Gemini は偽物（モック）に差し替え、本物へは通信しない（CLAUDE.md §4）。
 */
class GenerateCardDraftTest extends TestCase
{
    use RefreshDatabase;

    const URL = '/api/v1/ai/cards/generate';

    const INPUT_TEXT = 'Laravel の __invoke について';

    protected function setUp(): void
    {
        parent::setUp();

        // 万一本物の Gemini へ通信しようとしたら、テストを失敗させる（安全装置）
        Http::preventStrayRequests();
    }

    // ---------------------------------------------------------------
    // 正常系
    // ---------------------------------------------------------------

    public function test_依頼すると202とpendingのジョブが返り_jobが並ぶ(): void
    {
        Queue::fake();
        $guest = User::factory()->create(['is_guest' => true]);

        $response = $this->actingAs($guest)->postJson(self::URL, ['input_text' => self::INPUT_TEXT]);

        $record = AiGenerationJob::sole();
        $response->assertStatus(202)
            ->assertExactJson([
                'data' => [
                    'job_id' => $record->id,
                    'status' => 'pending',
                    'draft' => null,
                    'error_message' => null,
                ],
            ]);

        $this->assertSame($guest->id, $record->user_id);
        $this->assertSame(self::INPUT_TEXT, $record->input_text);
        Queue::assertPushed(GenerateCardDraftJob::class, function (GenerateCardDraftJob $job) use ($record) {
            return $job->aiGenerationJob->is($record);
        });
    }

    public function test_同期実行すると下書きが作られcompletedになる(): void
    {
        // Queue::fake() は使わず、phpunit.xml の sync キューでその場で Job を動かす。Gemini だけ偽物にする
        $draft = $this->validDraft();
        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) use ($draft) {
            $mock->shouldReceive('generateCardDraft')
                ->once()
                ->with(self::INPUT_TEXT)
                ->andReturn($draft);
        });
        $guest = User::factory()->create(['is_guest' => true]);

        $response = $this->actingAs($guest)->postJson(self::URL, ['input_text' => self::INPUT_TEXT]);

        // レスポンスは Action が持っている受付時点のモデルから作るので pending のまま
        $response->assertStatus(202)->assertJsonPath('data.status', 'pending');

        // DB 上は Job が最後まで動いて completed になっている
        $record = AiGenerationJob::sole();
        $this->assertSame('completed', $record->status);
        // MySQL の JSON 型は保存時に項目の並び順を入れ替えるため、順番を問わない assertEquals で比べる
        $this->assertEquals($draft, $record->result_payload);
        $this->assertNull($record->error_message);
    }

    // ---------------------------------------------------------------
    // 入力チェック（422）
    // ---------------------------------------------------------------

    public function test_入力が空_空白だけ_未送信なら422になり回数は減らない(): void
    {
        Queue::fake();
        $guest = User::factory()->create(['is_guest' => true]);

        $payloads = [
            ['input_text' => ''],      // 空文字
            ['input_text' => '   '],   // 空白だけ
            [],                        // input_text を送らない
        ];

        foreach ($payloads as $payload) {
            $this->actingAs($guest)->postJson(self::URL, $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors('input_text');
        }

        // 入力チェックは回数チェックより先なので、AI の利用回数もジョブの記録も増えない
        $this->assertSame(0, AiUsageLog::count());
        $this->assertSame(0, AiGenerationJob::count());
        Queue::assertNothingPushed();
    }

    public function test_5000文字は受け付け_5001文字は422になる(): void
    {
        Queue::fake();
        // 回数制限に影響されないよう、通常ユーザーで試す
        $user = User::factory()->create(['is_guest' => false]);
        $maxLength = GenerateCardDraftRequest::MAX_INPUT_TEXT_LENGTH;

        // 日本語（1文字が複数バイト）でも、バイト数ではなく文字数で数えることを確かめる
        $this->actingAs($user)->postJson(self::URL, ['input_text' => str_repeat('あ', $maxLength)])
            ->assertStatus(202);

        $this->actingAs($user)->postJson(self::URL, ['input_text' => str_repeat('あ', $maxLength + 1)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('input_text');

        $this->assertSame(1, AiGenerationJob::count());
    }

    // ---------------------------------------------------------------
    // ゲストの回数制限（429）
    // ---------------------------------------------------------------

    public function test_ゲスト本人の4回目は429になる(): void
    {
        Queue::fake();
        $guest = User::factory()->create(['is_guest' => true]);

        for ($i = 0; $i < AiRateLimiterService::GUEST_DAILY_LIMIT; $i++) {
            $this->actingAs($guest)->postJson(self::URL, ['input_text' => self::INPUT_TEXT])
                ->assertStatus(202);
        }

        $this->actingAs($guest)->postJson(self::URL, ['input_text' => self::INPUT_TEXT])
            ->assertStatus(429)
            // 開発中（APP_DEBUG=true）は例外の詳細も付くので、message の値だけを確かめる
            ->assertJsonPath('message', AiRateLimiterService::GUEST_LIMIT_MESSAGE)
            ->assertHeader('Retry-After');

        $this->assertSame(3, AiGenerationJob::count());
        Queue::assertPushed(GenerateCardDraftJob::class, 3);
    }

    public function test_全ゲスト合計101回目は429になる(): void
    {
        Queue::fake();
        // 他のゲストが今日すでに合計100回使った状態を作る
        $otherGuest = User::factory()->create(['is_guest' => true]);
        for ($i = 0; $i < AiRateLimiterService::ALL_GUESTS_DAILY_LIMIT; $i++) {
            $otherGuest->aiUsageLogs()->create(['action_type' => 'generate']);
        }

        // 本人はまだ0回だが、全体の上限で 429 になる
        $guest = User::factory()->create(['is_guest' => true]);
        $this->actingAs($guest)->postJson(self::URL, ['input_text' => self::INPUT_TEXT])
            ->assertStatus(429)
            // 開発中（APP_DEBUG=true）は例外の詳細も付くので、message の値だけを確かめる
            ->assertJsonPath('message', AiRateLimiterService::ALL_GUESTS_LIMIT_MESSAGE)
            ->assertHeader('Retry-After');

        $this->assertSame(0, AiGenerationJob::count());
        Queue::assertNothingPushed();
    }

    // ---------------------------------------------------------------
    // 認証
    // ---------------------------------------------------------------

    public function test_未ログインなら401になる(): void
    {
        Queue::fake();

        $this->postJson(self::URL, ['input_text' => self::INPUT_TEXT])
            ->assertStatus(401);

        $this->assertSame(0, AiGenerationJob::count());
        Queue::assertNothingPushed();
    }

    /**
     * 偽物の Gemini が返す下書き（GeminiClientInterface::generateCardDraft() の戻り値と同じ8項目）
     *
     * @return array<string, mixed>
     */
    private function validDraft(): array
    {
        return [
            'term' => '__invoke',
            'plain_summary' => '名前を呼ばずに () だけで動く特殊メソッド',
            'usage_context' => '1ファイル1処理のコントローラーを作るとき',
            'pitfall' => null,
            'category' => 'laravel',
            'code_example' => 'public function __invoke() {}',
            'code_explanation' => '1行目: クラスが呼ばれたときに動く入口',
            'suggested_tags' => ['コントローラー', '設計'],
        ];
    }
}
