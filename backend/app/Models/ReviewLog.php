<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'question_mode',
    'user_answer',
    'ai_rating',
    'ai_feedback',
    'stage_before',
    'stage_after',
    'reviewed_at',
])]
class ReviewLog extends Model
{
    /**
     * 履歴は後から更新しないため updated_at 列を使わない
     */
    const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage_before' => 'integer',
            'stage_after' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * この履歴を記録したユーザー
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * この履歴の対象カード
     *
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }
}
