<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * 作成から24時間以上たったゲストユーザーを削除する。
 *
 * routes/console.php で毎日 04:00（日本時間）に自動実行する。手動でも `sail artisan guests:delete-expired` で実行できる。
 * ゲストのカード・タグ・復習履歴・AI利用記録・AI下書きジョブは、外部キーの CASCADE で一緒に削除される。
 */
class DeleteExpiredGuestsCommand extends Command
{
    /**
     * ゲストを残しておく時間（docs/requirements.md 4章「作成から24時間以上経過したゲストユーザーを削除」）
     */
    const EXPIRE_HOURS = 24;

    /**
     * コマンド名（artisan の後ろに書く名前）
     *
     * @var string
     */
    protected $signature = 'guests:delete-expired';

    /**
     * `artisan list` に表示される説明
     *
     * @var string
     */
    protected $description = '作成から24時間以上たったゲストユーザーを削除する';

    public function handle(): int
    {
        // この日時「以前」に作られたゲストが削除対象（ちょうど24時間前に作られたゲストも含む）
        $expiredBefore = now()->subHours(self::EXPIRE_HOURS);

        // 通常ユーザーを絶対に消さないよう、必ず is_guest = true で絞り込む
        $deletedCount = User::where('is_guest', true)
            ->where('created_at', '<=', $expiredBefore)
            ->delete();

        $this->info("期限切れのゲストユーザーを {$deletedCount} 人削除しました。");

        return self::SUCCESS;
    }
}
