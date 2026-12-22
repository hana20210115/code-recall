<?php

namespace App\Policies;

use App\Models\AiGenerationJob;
use App\Models\User;

/**
 * AI 下書き生成ジョブを見てよいかを判定する。
 *
 * 依頼した本人だけに許可する（他人のジョブは 403 にする。下書きの中身や入力した文章を他人に見せないため）。
 * Controller から Gate::authorize('view', $aiGenerationJob) のように呼び出す。
 * 依頼（POST）は「自分のジョブ」を作るだけなので、ここでは判定しない。
 */
class AiGenerationJobPolicy
{
    /**
     * ジョブの状態と下書きを見てよいか
     */
    public function view(User $user, AiGenerationJob $aiGenerationJob): bool
    {
        return $user->id === $aiGenerationJob->user_id;
    }
}
