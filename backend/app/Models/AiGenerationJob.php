<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AI 下書き生成ジョブの「DB 上の記録」。
 * Queue で実行される Job クラス（app/Jobs/）とは別物。
 */
#[Fillable(['input_text', 'status', 'result_payload', 'error_message'])]
class AiGenerationJob extends Model
{
    // 保存時に id へ UUID を自動でセットする
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result_payload' => 'array',
        ];
    }

    /**
     * このジョブを依頼したユーザー
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
