<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ユーザー情報を API レスポンス用の JSON に整える。
 *
 * パスワードなどの秘密の項目を誤って返さないよう、返す項目をここで明示的に決める。
 * 残りAI回数（remaining_ai_uses）は、withRemainingAiUses() を呼んだとき（GET /api/v1/auth/me）だけ返す。
 */
class UserResource extends JsonResource
{
    /**
     * remaining_ai_uses をレスポンスに含めるかどうか
     */
    private bool $includesRemainingAiUses = false;

    /**
     * 今日の残りAI回数（ゲストは0以上の整数、通常ユーザーは制限なしなので null）
     */
    private ?int $remainingAiUses = null;

    /**
     * レスポンスに残りAI回数を含める。
     *
     * @param  int|null  $remainingAiUses  AiRateLimiterService::remainingCount() の結果
     */
    public function withRemainingAiUses(?int $remainingAiUses): static
    {
        $this->includesRemainingAiUses = true;
        $this->remainingAiUses = $remainingAiUses;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_guest' => $this->is_guest,
            // withRemainingAiUses() を呼んでいなければ、項目ごとレスポンスから消える。
            // 呼んでいれば、値が null（通常ユーザー）でも項目は残る
            'remaining_ai_uses' => $this->when($this->includesRemainingAiUses, $this->remainingAiUses),
        ];
    }
}
