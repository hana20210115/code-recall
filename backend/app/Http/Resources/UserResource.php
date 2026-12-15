<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ユーザー情報を API レスポンス用の JSON に整える。
 *
 * パスワードなどの秘密の項目を誤って返さないよう、返す項目をここで明示的に決める。
 * ※ 残りAI回数（api.md の me）は、計算を担当する AiRateLimiterService とあわせて PR #4 で追加する。
 */
class UserResource extends JsonResource
{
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
        ];
    }
}
