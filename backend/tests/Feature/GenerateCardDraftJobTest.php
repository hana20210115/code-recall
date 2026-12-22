<?php

namespace Tests\Feature;

use App\Jobs\GenerateCardDraftJob;
use App\Models\AiGenerationJob;
use App\Models\User;
use App\Services\GeminiClientInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * GenerateCardDraftJob のテスト。
 *
 * phpunit.xml で QUEUE_CONNECTION=sync にしているので、dispatch() するとその場で Job が実行される。
 * Gemini は偽物（モック）に差し替え、本物へは通信しない（CLAUDE.md §4）。
 */
class GenerateCardDraftJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 万一本物の Gemini へ通信しようとしたら、テストを失敗させる（安全装置）
        Http::preventStrayRequests();
    }

    public function test_成功するとcompletedになり下書きが保存される(): void
    {
        $record = $this->createRecord();

        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) {
            $mock->shouldReceive('generateCardDraft')
                ->once()
                ->with('Laravel の __invoke について')
                ->andReturn($this->validDraft());
        });

        GenerateCardDraftJob::dispatch($record);

        $record->refresh();
        $this->assertSame('completed', $record->status);
        // MySQL の JSON 型は保存時に項目の並び順を入れ替えるため、順番を問わない assertEquals で比べる
        $this->assertEquals($this->validDraft(), $record->result_payload);
        $this->assertNull($record->error_message);
    }

    public function test_geminiを呼ぶ時点ではprocessingになっている(): void
    {
        $record = $this->createRecord();
        $statusWhileCalling = null;

        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) use ($record, &$statusWhileCalling) {
            $mock->shouldReceive('generateCardDraft')
                ->once()
                ->andReturnUsing(function () use ($record, &$statusWhileCalling) {
                    // Gemini を呼んでいる最中に、DB 上の状態を読んでおく
                    $statusWhileCalling = AiGenerationJob::find($record->id)->status;

                    return $this->validDraft();
                });
        });

        GenerateCardDraftJob::dispatch($record);

        $this->assertSame('processing', $statusWhileCalling);
    }

    public function test_geminiが失敗するとfailedになり決まったメッセージだけが入る(): void
    {
        $record = $this->createRecord();

        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) {
            $mock->shouldReceive('generateCardDraft')
                ->once()
                ->andThrow(new RuntimeException('Gemini API が 500 を返しました'));
        });

        // sync キューは failed() を呼んだあとで例外を投げ直すので、受け止めてから DB を確かめる
        $thrown = null;
        try {
            GenerateCardDraftJob::dispatch($record);
        } catch (RuntimeException $exception) {
            $thrown = $exception;
        }
        $this->assertNotNull($thrown);

        $record->refresh();
        $this->assertSame('failed', $record->status);
        $this->assertSame(GenerateCardDraftJob::FAILED_MESSAGE, $record->error_message);
        $this->assertNull($record->result_payload);
        // 内部向けの文（状態コードなど）は、ユーザーに見せるメッセージに混ざらない
        $this->assertStringNotContainsString('500', $record->error_message);
    }

    public function test_時間切れなどでfailedが直接呼ばれてもfailedになる(): void
    {
        $record = $this->createRecord();
        // 処理の途中で止まった状態を作る
        $record->update(['status' => 'processing']);

        // Worker の時間切れでは handle() の外から failed() が呼ばれるので、同じように直接呼ぶ
        (new GenerateCardDraftJob($record))->failed(new RuntimeException('時間切れ'));

        $record->refresh();
        $this->assertSame('failed', $record->status);
        $this->assertSame(GenerateCardDraftJob::FAILED_MESSAGE, $record->error_message);
        $this->assertNull($record->result_payload);
    }

    public function test_ゲストが削除済みなら_geminiを呼ばずに_jobが捨てられる(): void
    {
        $record = $this->createRecord();

        $this->mock(GeminiClientInterface::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('generateCardDraft');
        });

        // 期限切れゲストの削除と同じく、ユーザーを消す（記録も CASCADE で消える）
        $record->user->delete();
        $this->assertDatabaseMissing('ai_generation_jobs', ['id' => $record->id]);

        // 記録が見つからなくても例外にならず、Job が静かに捨てられる
        GenerateCardDraftJob::dispatch($record);

        $this->assertDatabaseMissing('ai_generation_jobs', ['id' => $record->id]);
    }

    /**
     * pending 状態のジョブ記録を、ゲストユーザーの持ち物として作る
     */
    private function createRecord(): AiGenerationJob
    {
        $user = User::factory()->create(['is_guest' => true]);

        return $user->aiGenerationJobs()->create([
            'input_text' => 'Laravel の __invoke について',
            'status' => 'pending',
        ]);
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
