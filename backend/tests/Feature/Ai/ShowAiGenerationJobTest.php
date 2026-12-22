<?php

namespace Tests\Feature\Ai;

use App\Jobs\GenerateCardDraftJob;
use App\Models\AiGenerationJob;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * GET /api/v1/ai/cards/jobs/{jobId} のテスト。
 *
 * ジョブの記録はテストの中で直接作り、状態を書き換えて用意する（Job も Gemini も動かさない）。
 */
class ShowAiGenerationJobTest extends TestCase
{
    use RefreshDatabase;

    const URL = '/api/v1/ai/cards/jobs/';

    // ---------------------------------------------------------------
    // 正常系
    // ---------------------------------------------------------------

    public function test_処理中のジョブはstatusだけが返る(): void
    {
        $user = User::factory()->create();

        foreach (['pending', 'processing'] as $status) {
            $record = $this->createRecord($user, ['status' => $status]);

            $this->actingAs($user)->getJson(self::URL.$record->id)
                ->assertStatus(200)
                ->assertExactJson([
                    'data' => [
                        'job_id' => $record->id,
                        'status' => $status,
                        'draft' => null,
                        'error_message' => null,
                    ],
                ]);
        }
    }

    public function test_完了したジョブは下書きが返る(): void
    {
        $user = User::factory()->create();
        $record = $this->createRecord($user, [
            'status' => 'completed',
            'result_payload' => $this->validDraft(),
        ]);

        $response = $this->actingAs($user)->getJson(self::URL.$record->id)
            ->assertStatus(200)
            ->assertJsonPath('data.job_id', $record->id)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.error_message', null);

        // MySQL の JSON 型は保存時に項目の並び順を入れ替えるため、順番を問わない assertEquals で比べる
        $this->assertEquals($this->validDraft(), $response->json('data.draft'));
    }

    public function test_失敗したジョブはエラーメッセージが返る(): void
    {
        $user = User::factory()->create();
        $record = $this->createRecord($user, [
            'status' => 'failed',
            'error_message' => GenerateCardDraftJob::FAILED_MESSAGE,
        ]);

        $this->actingAs($user)->getJson(self::URL.$record->id)
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'job_id' => $record->id,
                    'status' => 'failed',
                    'draft' => null,
                    'error_message' => GenerateCardDraftJob::FAILED_MESSAGE,
                ],
            ]);
    }

    // ---------------------------------------------------------------
    // 認可・存在チェック・認証
    // ---------------------------------------------------------------

    public function test_他人のジョブは403になり中身を返さない(): void
    {
        $owner = User::factory()->create();
        $record = $this->createRecord($owner, [
            'status' => 'completed',
            'result_payload' => $this->validDraft(),
        ]);
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)->getJson(self::URL.$record->id)
            ->assertStatus(403)
            ->assertJsonMissingPath('data');
    }

    public function test_存在しないidは404になる(): void
    {
        $user = User::factory()->create();

        // UUID の形をしているが、DB に無い ID
        $this->actingAs($user)->getJson(self::URL.Str::uuid())
            ->assertStatus(404);

        // UUID の形でない文字列
        $this->actingAs($user)->getJson(self::URL.'abc')
            ->assertStatus(404);
    }

    public function test_未ログインなら401になる(): void
    {
        $record = $this->createRecord(User::factory()->create(), ['status' => 'pending']);

        $this->getJson(self::URL.$record->id)
            ->assertStatus(401);
    }

    public function test_ポーリングしてもaiの利用回数は減らない(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $record = $this->createRecord($guest, ['status' => 'processing']);

        // 画面は完了まで2秒ごとに問い合わせるので、何回呼んでも回数に数えないことを確かめる
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($guest)->getJson(self::URL.$record->id)
                ->assertStatus(200);
        }

        $this->assertSame(0, AiUsageLog::count());
    }

    /**
     * 指定したユーザーのジョブの記録を作る
     *
     * @param  array<string, mixed>  $attributes  status・result_payload・error_message など、上書きしたい項目
     */
    private function createRecord(User $user, array $attributes): AiGenerationJob
    {
        $defaults = ['input_text' => 'Laravel の __invoke について'];

        return $user->aiGenerationJobs()->create(array_merge($defaults, $attributes));
    }

    /**
     * 完了したジョブに入っている下書き（GeminiClientInterface::generateCardDraft() の戻り値と同じ8項目）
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
