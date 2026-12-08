<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['action_type'])]
class AiUsageLog extends Model
{
    /**
     * 記録は後から更新しないため updated_at 列を使わない
     */
    const UPDATED_AT = null;

    /**
     * AI を使ったユーザー
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
