<?php

namespace App\Models;

use Database\Factories\CardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'term',
    'plain_summary',
    'usage_context',
    'pitfall',
    'category',
    'code_example',
    'code_explanation',
    'review_stage',
    'next_review_at',
    'last_reviewed_at',
])]
class Card extends Model
{
    /** @use HasFactory<CardFactory> */
    use HasFactory;

    /**
     * カテゴリとして選べる値（docs/database.md の cards.category。入力チェックと一覧の絞り込みで使う）
     */
    const CATEGORIES = ['laravel', 'php', 'react', 'typescript', 'sql', 'git', 'design', 'other'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'review_stage' => 'integer',
            'next_review_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
        ];
    }

    /**
     * このカードを所有するユーザー
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * このカードに付いているタグ一覧
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * このカードの復習履歴一覧
     *
     * @return HasMany<ReviewLog, $this>
     */
    public function reviewLogs(): HasMany
    {
        return $this->hasMany(ReviewLog::class);
    }

    /**
     * 復習期限が来ているカードだけに絞り込む（$user->cards()->due() のように使う）
     *
     * 「今日の復習」の一覧とダッシュボードの件数がずれないよう、条件をここ1か所にまとめている。
     *
     * @param  Builder<Card>  $query
     */
    public function scopeDue(Builder $query): void
    {
        // 期限ちょうどの時刻も「期限が来た」に含めるため <= で比べる
        $query->where('next_review_at', '<=', now());
    }

    /**
     * コード読解で出題できるコードがあるか（null・空文字・空白だけなら「なし」。GeminiClient の判定と同じ基準）
     */
    public function hasCodeExample(): bool
    {
        return $this->code_example !== null && trim($this->code_example) !== '';
    }
}
