<?php

namespace Tests\Feature\Guest;

use App\Actions\CreateGuestUserAction;
use App\Models\Card;
use App\Models\ReviewLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResetGuestDataTest extends TestCase
{
    use RefreshDatabase;

    /**
     * プリセットカードの件数（database/data/preset_cards.json）
     */
    const PRESET_COUNT = 12;

    /**
     * ゲストで最初から「今日の復習」になっているカードの件数
     */
    const DUE_COUNT = 3;

    /**
     * ゲストを、ゲストログイン直後と同じ状態で作る
     */
    private function createGuest(): User
    {
        return app(CreateGuestUserAction::class)->execute();
    }

    /**
     * 指定したカードに復習履歴を1件付ける
     */
    private function addReviewLog(User $user, Card $card): void
    {
        $reviewLog = new ReviewLog([
            'question_mode' => 'term_to_explain',
            'user_answer' => 'テスト用の回答',
            'ai_rating' => 'perfect',
            'ai_feedback' => 'テスト用のフィードバック',
            'stage_before' => 0,
            'stage_after' => 1,
            'reviewed_at' => now(),
        ]);
        // user_id と card_id は一括代入の対象外なので、1つずつ入れる
        $reviewLog->user_id = $user->id;
        $reviewLog->card_id = $card->id;
        $reviewLog->save();
    }

    public function test_ゲストのカード_タグ_復習履歴が初期状態に戻る(): void
    {
        $guest = $this->createGuest();
        $presetTagNames = $guest->tags()->orderBy('name')->pluck('name')->all();

        // ゲストが体験中にいろいろ操作した状態を作る
        $guest->cards()->first()->delete();
        $guest->cards()->first()->update(['review_stage' => 3, 'next_review_at' => now()->addDays(14)]);
        Card::factory()->create(['user_id' => $guest->id, 'term' => '自分で追加したカード']);
        $guest->tags()->create(['name' => '自分で追加したタグ']);
        $this->addReviewLog($guest, $guest->cards()->first());

        $response = $this->actingAs($guest)->postJson('/api/v1/guest/reset');

        $response->assertNoContent();
        // カードはプリセット12件に戻り、そのうち3件が今日の復習、すべて Stage 0
        $this->assertSame(self::PRESET_COUNT, $guest->cards()->count());
        $this->assertSame(self::DUE_COUNT, $guest->cards()->where('next_review_at', '<=', now())->count());
        $this->assertSame(0, $guest->cards()->where('review_stage', '>', 0)->count());
        $this->assertSame(0, $guest->cards()->where('term', '自分で追加したカード')->count());
        // タグはプリセットのタグだけに戻る
        $this->assertSame($presetTagNames, $guest->tags()->orderBy('name')->pluck('name')->all());
        // 復習履歴は0件になる
        $this->assertSame(0, $guest->reviewLogs()->count());
    }

    public function test_初期化してもai利用記録は残る(): void
    {
        $guest = $this->createGuest();
        $guest->aiUsageLogs()->create(['action_type' => 'generate']);
        $guest->aiUsageLogs()->create(['action_type' => 'grade']);

        $this->actingAs($guest)->postJson('/api/v1/guest/reset')->assertNoContent();

        // 消すと「1日3回」の制限をすり抜けられるので、2件とも残っている
        $this->assertSame(2, $guest->aiUsageLogs()->count());
    }

    public function test_ほかのゲストのデータは変わらない(): void
    {
        $guest = $this->createGuest();
        $otherGuest = $this->createGuest();
        Card::factory()->create(['user_id' => $otherGuest->id]);
        $this->addReviewLog($otherGuest, $otherGuest->cards()->first());

        $this->actingAs($guest)->postJson('/api/v1/guest/reset')->assertNoContent();

        // もう1人のゲストは、プリセット12件＋自分で追加した1件のまま
        $this->assertSame(self::PRESET_COUNT + 1, $otherGuest->cards()->count());
        $this->assertSame(1, $otherGuest->reviewLogs()->count());
    }

    public function test_通常ユーザーが呼ぶと403を返しデータは変わらない(): void
    {
        $user = User::factory()->create(['is_guest' => false]);
        Card::factory()->create(['user_id' => $user->id, 'term' => '大事なカード']);

        $response = $this->actingAs($user)->postJson('/api/v1/guest/reset');

        $response->assertForbidden()
            ->assertJsonPath('message', 'デモデータの初期化は、ゲストユーザーのみ利用できます。');
        // カードが消されたり、プリセットが足されたりしていない
        $this->assertSame(1, $user->cards()->count());
        $this->assertSame('大事なカード', $user->cards()->first()->term);
    }

    public function test_未ログインなら401を返す(): void
    {
        $response = $this->postJson('/api/v1/guest/reset');

        $response->assertUnauthorized();
    }
}
