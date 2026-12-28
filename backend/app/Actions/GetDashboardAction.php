<?php

namespace App\Actions;

use App\Models\ReviewLog;
use App\Models\User;
use App\Services\AiRateLimiterService;
use App\Services\SpacedRepetitionService;
use Illuminate\Database\Eloquent\Collection;

/**
 * ダッシュボード（S-02）に表示する件数・最近の復習履歴・残りAI回数を集める。
 */
class GetDashboardAction
{
    /**
     * 「最近の復習履歴」に出す件数
     */
    const RECENT_REVIEW_COUNT = 5;

    public function __construct(
        private AiRateLimiterService $aiRateLimiterService,
    ) {}

    /**
     * @param  User  $user  ダッシュボードを見るユーザー（このユーザーのデータだけを集める）
     * @return array{
     *     due_count: int,
     *     total_cards: int,
     *     stage_counts: array<int, array{stage: int, count: int}>,
     *     recent_reviews: Collection<int, ReviewLog>,
     *     remaining_ai_uses: int|null
     * }
     */
    public function execute(User $user): array
    {
        // ステージごとの件数を1回の SQL で数える（結果は「ステージ => 件数」。例：[0 => 10, 1 => 2]）
        $countsByStage = $user->cards()
            ->selectRaw('review_stage, COUNT(*) as card_count')
            ->groupBy('review_stage')
            ->pluck('card_count', 'review_stage');

        // カードが1枚もないステージは SQL の結果に出てこないので、0件として補い、必ず0〜5の6つをそろえる
        $stageCounts = [];
        $totalCards = 0;
        for ($stage = 0; $stage <= SpacedRepetitionService::MAX_STAGE; $stage++) {
            $count = (int) $countsByStage->get($stage, 0);
            $stageCounts[] = ['stage' => $stage, 'count' => $count];
            $totalCards += $count;
        }

        // 並び順は復習履歴の一覧（ListReviewLogsAction）とそろえる
        $recentReviews = $user->reviewLogs()
            ->with('card:id,term')
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_REVIEW_COUNT)
            ->get();

        return [
            // 「今日の復習」の一覧と同じ due() で数えるので、件数がずれない
            'due_count' => $user->cards()->due()->count(),
            'total_cards' => $totalCards,
            'stage_counts' => $stageCounts,
            'recent_reviews' => $recentReviews,
            'remaining_ai_uses' => $this->aiRateLimiterService->remainingCount($user),
        ];
    }
}
