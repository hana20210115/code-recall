<?php

namespace App\Actions;

use App\Jobs\GenerateCardDraftJob;
use App\Models\AiGenerationJob;
use App\Models\User;
use App\Services\AiRateLimiterService;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;

/**
 * AI 下書き生成を受け付ける。AI の利用回数を1回数え、ジョブの記録を作ってから、キューに Job を並べる。
 *
 * Gemini を呼ぶのはキューの中の GenerateCardDraftJob なので、ここではすぐに処理を返せる（画面には 202 を返す）。
 */
class StartCardDraftGenerationAction
{
    public function __construct(
        private AiRateLimiterService $aiRateLimiterService,
    ) {}

    /**
     * @param  User  $user  下書きを依頼したユーザー（ジョブの記録の持ち主になる）
     * @param  string  $inputText  ユーザーが貼ったドキュメントの抜粋・エラー文・用語
     * @return AiGenerationJob 作ったジョブの記録（status は pending）
     *
     * @throws ThrottleRequestsException ゲストが本人または全体の上限に達しているとき（HTTP 429。記録は作らない）
     */
    public function execute(User $user, string $inputText): AiGenerationJob
    {
        // 回数の記録とジョブの記録を、1つのトランザクションでまとめて保存する。
        // 記録の作成で失敗したら回数の記録も取り消され、「回数だけ減った」状態が残らない
        $record = DB::transaction(function () use ($user, $inputText) {
            // ゲストが上限なら、ここで 429 の例外が出て、下の記録は作られない
            $this->aiRateLimiterService->consume($user, AiRateLimiterService::ACTION_GENERATE);

            // DB の初期値も pending だが、手元のモデルには入らないので明示する（このまま 202 のレスポンスに使う）
            return $user->aiGenerationJobs()->create([
                'input_text' => $inputText,
                'status' => 'pending',
            ]);
        });

        // 記録が確定してから Job を並べる（確定前に Worker が動くと、まだ DB に無い記録を探してしまうため）
        GenerateCardDraftJob::dispatch($record);

        return $record;
    }
}
