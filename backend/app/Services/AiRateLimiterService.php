<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ゲストの AI 利用回数（下書き生成・回答採点の合計）を数え、上限を超えたら 429 にする。
 *
 * ルールの正本は docs/requirements.md 4章。「1日」は日本時間 0:00 で区切る。
 * 通常ユーザーは回数制限なしだが、利用の記録は全員分 ai_usage_logs に残す。
 *
 * ※ 毎日 04:00 の期限切れゲスト削除で、そのゲストの当日分の記録も CASCADE で消えるため、
 *    全ゲスト合計がその分だけ少なく数えられることがある（影響が小さいので許容している）。
 */
class AiRateLimiterService
{
    /**
     * ゲスト本人が1日に AI を使える回数
     */
    const GUEST_DAILY_LIMIT = 3;

    /**
     * 全ゲストの合計で1日に AI を使える回数（ゲストを作り直して本人の上限をすり抜けるのを防ぐ）
     */
    const ALL_GUESTS_DAILY_LIMIT = 100;

    /**
     * ai_usage_logs.action_type の値（下書き生成／回答採点）
     */
    const ACTION_GENERATE = 'generate';

    const ACTION_GRADE = 'grade';

    /**
     * 「1日」を区切るタイムゾーン（日本時間 0:00 で日付が変わる）
     */
    const DAY_BOUNDARY_TIMEZONE = 'Asia/Tokyo';

    /**
     * 429 のメッセージ（docs/screens.md 1.3）
     */
    const GUEST_LIMIT_MESSAGE = 'ゲストのAI利用は1日3回までです。今日の回数を使い切ったため、日本時間0時以降に再度お試しください。';

    const ALL_GUESTS_LIMIT_MESSAGE = '現在、ゲスト全体のAI利用が今日の上限に達しています。日本時間0時以降に再度お試しください。';

    /**
     * AI を1回使う。ゲストは上限を確かめてから記録し、上限に達していれば 429 の例外を投げる。
     *
     * Gemini を呼ぶ前に呼び出すこと（失敗しても回数は戻さない。わざと失敗させて何度も試せないようにするため）。
     *
     * @param  User  $user  AI を使うユーザー
     * @param  string  $actionType  generate（下書き生成）か grade（回答採点）
     *
     * @throws InvalidArgumentException $actionType が generate / grade のどちらでもないとき
     * @throws ThrottleRequestsException ゲストが本人または全体の上限に達しているとき（HTTP 429）
     */
    public function consume(User $user, string $actionType): void
    {
        if ($actionType !== self::ACTION_GENERATE && $actionType !== self::ACTION_GRADE) {
            throw new InvalidArgumentException("action_type は generate / grade のどちらかで指定してください（受け取った値：{$actionType}）");
        }

        // 通常ユーザーは回数制限なし。記録だけ残す
        if (! $user->is_guest) {
            $user->aiUsageLogs()->create(['action_type' => $actionType]);

            return;
        }

        DB::transaction(function () use ($user, $actionType) {
            // 同じゲストのリクエストが同時に来ても、全部が「まだ0回」と判断して通らないよう、
            // 本人の users の行をロックして1件ずつ順番に処理させる（ロックはトランザクションの終わりに外れる）
            User::whereKey($user->id)->lockForUpdate()->first();

            if ($this->countTodayUses($user) >= self::GUEST_DAILY_LIMIT) {
                $this->throwLimitExceeded(self::GUEST_LIMIT_MESSAGE);
            }

            if ($this->countTodayUsesOfAllGuests() >= self::ALL_GUESTS_DAILY_LIMIT) {
                $this->throwLimitExceeded(self::ALL_GUESTS_LIMIT_MESSAGE);
            }

            $user->aiUsageLogs()->create(['action_type' => $actionType]);
        });
    }

    /**
     * 今日あと何回 AI を使えるかを返す（本人の残りと全ゲスト合計の残りのうち、少ない方）。
     *
     * @param  User  $user  回数を知りたいユーザー
     * @return int|null ゲストなら0以上の回数。通常ユーザーは制限がないので null
     */
    public function remainingCount(User $user): ?int
    {
        if (! $user->is_guest) {
            return null;
        }

        $guestRemaining = self::GUEST_DAILY_LIMIT - $this->countTodayUses($user);
        $allGuestsRemaining = self::ALL_GUESTS_DAILY_LIMIT - $this->countTodayUsesOfAllGuests();

        // 同時アクセスで上限をわずかに超えることがあるため、マイナスにはしない
        return max(0, min($guestRemaining, $allGuestsRemaining));
    }

    /**
     * 日本時間の「今日の 0:00」を、UTC に直して返す。
     *
     * DB の日時は UTC で保存されている。Eloquent の where() は Carbon のタイムゾーンを変えずに文字列にするので、
     * 日本時間のまま渡すと9時間ずれて数えてしまう。そのため UTC に戻してから使う。
     */
    private function startOfTodayInUtc(): CarbonImmutable
    {
        return CarbonImmutable::now()
            ->setTimezone(self::DAY_BOUNDARY_TIMEZONE)
            ->startOfDay()
            ->setTimezone('UTC');
    }

    /**
     * そのユーザーが今日（日本時間 0:00 以降）AI を使った回数
     */
    private function countTodayUses(User $user): int
    {
        // 0:00:00 ちょうどの記録も今日に含めるため >= で比べる
        return $user->aiUsageLogs()
            ->where('created_at', '>=', $this->startOfTodayInUtc())
            ->count();
    }

    /**
     * 全ゲストが今日（日本時間 0:00 以降）AI を使った回数の合計（通常ユーザーの分は数えない）
     */
    private function countTodayUsesOfAllGuests(): int
    {
        return AiUsageLog::where('created_at', '>=', $this->startOfTodayInUtc())
            ->whereHas('user', function ($query) {
                $query->where('is_guest', true);
            })
            ->count();
    }

    /**
     * 429 の例外を投げる。Retry-After には、日本時間の次の 0:00 までの秒数を入れる。
     *
     * @throws ThrottleRequestsException
     */
    private function throwLimitExceeded(string $message): never
    {
        $nextStartOfDay = $this->startOfTodayInUtc()->addDay();
        // diffInSeconds は小数を返すので、切り上げて整数の秒にする
        $retryAfterSeconds = (int) ceil(CarbonImmutable::now()->diffInSeconds($nextStartOfDay));

        throw new ThrottleRequestsException($message, headers: ['Retry-After' => $retryAfterSeconds]);
    }
}
