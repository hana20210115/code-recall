<?php

namespace App\Jobs;

use App\Models\AiGenerationJob;
use App\Services\GeminiClientInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * キューの中で Gemini を呼び出し、カードの下書きを作って ai_generation_jobs の記録に保存する。
 *
 * 状態は pending → processing → completed（成功）／failed（失敗）と進む。
 * 画面はこの状態を GET /api/v1/ai/cards/jobs/{jobId} でポーリングして待つ（docs/requirements.md 3.3）。
 */
class GenerateCardDraftJob implements ShouldQueue
{
    use Queueable;

    /**
     * 失敗したときにユーザーへ見せるメッセージ（例外の詳しい中身はログにだけ残し、画面には出さない）
     */
    const FAILED_MESSAGE = 'AIによる下書きの作成に失敗しました。時間をおいて再試行してください。';

    /**
     * 実行する回数（再試行しない）
     * 再試行すると、画面がポーリングで待つ60秒を超えることがあるため。失敗したら画面の「再試行」から送り直してもらう
     */
    public $tries = 1;

    /**
     * 1回の実行で待つ最大の秒数
     * Gemini の応答を待つ最大30秒（GeminiClient::DRAFT_TIMEOUT_SECONDS）に余裕を足した値。
     * config/queue.php の retry_after（90秒）より短くして、同じジョブが2回動かないようにする
     */
    public $timeout = 40;

    /**
     * 実行前に記録が消えていたら（期限切れゲストの削除で CASCADE された場合など）、エラーにせず捨てる
     */
    public $deleteWhenMissingModels = true;

    /**
     * @param  AiGenerationJob  $aiGenerationJob  下書きを作る対象の記録（キューには ID だけが保存され、実行時に DB から読み直される）
     */
    public function __construct(
        public AiGenerationJob $aiGenerationJob,
    ) {}

    /**
     * Worker がこの Job を取り出したときに動く本体。
     *
     * 例外はここでは受け止めない。失敗時の処理は failed() にまとめている。
     */
    public function handle(GeminiClientInterface $geminiClient): void
    {
        // ポーリング中の画面に「処理を始めた」ことを伝える
        $this->aiGenerationJob->update(['status' => 'processing']);

        $draft = $geminiClient->generateCardDraft($this->aiGenerationJob->input_text);

        $this->aiGenerationJob->update([
            'status' => 'completed',
            'result_payload' => $draft,
            'error_message' => null,
        ]);
    }

    /**
     * Job が失敗したときに Laravel が呼ぶ（Gemini のエラー・時間切れのどちらでも呼ばれる）。
     *
     * 例外の中身は Worker がログと failed_jobs テーブルに残すので、ここでは決まったメッセージだけを保存する。
     */
    public function failed(?Throwable $exception): void
    {
        $this->aiGenerationJob->update([
            'status' => 'failed',
            'result_payload' => null,
            'error_message' => self::FAILED_MESSAGE,
        ]);
    }
}
