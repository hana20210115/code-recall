<?php

namespace Tests\Feature\Guest;

use App\Actions\CreateGuestUserAction;
use App\Models\Card;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteExpiredGuestsCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * プリセットカードの件数（database/data/preset_cards.json）
     */
    const PRESET_COUNT = 12;

    protected function setUp(): void
    {
        parent::setUp();

        // 「ちょうど24時間前」を正確に比べられるよう、テスト中の時刻を秒単位で固定する（DB の TIMESTAMP は秒まで）
        $this->freezeSecond();
    }

    /**
     * 指定した分数だけ前に作られたゲストを、ゲストログインと同じ処理で作る
     */
    private function createGuestMinutesAgo(int $minutesAgo): User
    {
        // 作った時刻を過去にするため、いったん時計を戻してから作り、固定していた「今」に戻す
        // （travelBack() は固定を外して実際の時刻に戻してしまうため使わない）
        $now = now();
        $this->travelTo($now->copy()->subMinutes($minutesAgo));
        $guest = app(CreateGuestUserAction::class)->execute();
        $this->travelTo($now);

        return $guest;
    }

    public function test_作成から25時間たったゲストは関連データごと削除される(): void
    {
        $guest = $this->createGuestMinutesAgo(25 * 60);
        $guest->aiUsageLogs()->create(['action_type' => 'generate']);

        $this->artisan('guests:delete-expired')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $guest->id]);
        // 外部キーの CASCADE で、カード・タグ・AI利用記録も残っていない
        $this->assertDatabaseMissing('cards', ['user_id' => $guest->id]);
        $this->assertDatabaseMissing('tags', ['user_id' => $guest->id]);
        $this->assertDatabaseMissing('ai_usage_logs', ['user_id' => $guest->id]);
        $this->assertDatabaseCount('card_tag', 0);
    }

    public function test_作成からちょうど24時間のゲストは削除される(): void
    {
        $guest = $this->createGuestMinutesAgo(24 * 60);

        $this->artisan('guests:delete-expired')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $guest->id]);
    }

    public function test_作成から23時間59分のゲストは残る(): void
    {
        $guest = $this->createGuestMinutesAgo(24 * 60 - 1);

        $this->artisan('guests:delete-expired')->assertSuccessful();

        $this->assertDatabaseHas('users', ['id' => $guest->id]);
        $this->assertSame(self::PRESET_COUNT, $guest->cards()->count());
    }

    public function test_古い通常ユーザーは削除されない(): void
    {
        // 1年前に登録した通常ユーザー
        $now = now();
        $this->travelTo($now->copy()->subYear());
        $user = User::factory()->create(['is_guest' => false]);
        Card::factory()->create(['user_id' => $user->id]);
        $this->travelTo($now);

        $this->artisan('guests:delete-expired')->assertSuccessful();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertSame(1, $user->cards()->count());
    }

    public function test_削除した人数を表示して正常終了する(): void
    {
        $this->createGuestMinutesAgo(25 * 60);
        $this->createGuestMinutesAgo(48 * 60);
        $newGuest = $this->createGuestMinutesAgo(10);

        $this->artisan('guests:delete-expired')
            ->expectsOutput('期限切れのゲストユーザーを 2 人削除しました。')
            ->assertSuccessful();

        // 新しいゲストだけが残っている
        $this->assertSame([$newGuest->id], User::pluck('id')->all());
    }

    public function test_期限切れのゲストがいなくても正常終了する(): void
    {
        $this->artisan('guests:delete-expired')
            ->expectsOutput('期限切れのゲストユーザーを 0 人削除しました。')
            ->assertSuccessful();
    }

    public function test_毎日4時_日本時間_に実行するよう登録されている(): void
    {
        $schedule = app(Schedule::class);

        // 登録されたスケジュールの中から、このコマンドのものを探す
        $events = array_filter($schedule->events(), function (Event $event) {
            return str_contains($event->command, 'guests:delete-expired');
        });

        $this->assertCount(1, $events);
        $event = array_values($events)[0];
        // cron 式「0 4 * * *」＝ 毎日 4時0分
        $this->assertSame('0 4 * * *', $event->expression);
        $this->assertSame('Asia/Tokyo', $event->timezone);
    }
}
