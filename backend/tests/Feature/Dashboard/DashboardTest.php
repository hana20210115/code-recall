<?php

namespace Tests\Feature\Dashboard;

use App\Models\Card;
use App\Models\ReviewLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/v1/dashboard のテスト。
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    const URL = '/api/v1/dashboard';

    protected function setUp(): void
    {
        parent::setUp();

        // 「今日」の AI 利用回数も数えるので、日付の変わり目にかからない時刻に固定する
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Tokyo'));
    }

    public function test_カードも履歴もない通常ユーザーは_すべて0と空になる(): void
    {
        $user = User::factory()->create(['is_guest' => false]);

        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'due_count' => 0,
                    'total_cards' => 0,
                    'stage_counts' => $this->stageCounts([0, 0, 0, 0, 0, 0]),
                    'recent_reviews' => [],
                    'remaining_ai_uses' => null,
                ],
            ]);
    }

    public function test_復習待ちは期限が来たカードだけを数え_今日の復習の件数と一致する(): void
    {
        $user = User::factory()->create();
        Card::factory()->count(2)->for($user)->due()->create();
        // 期限ちょうどは含み、1秒後は含まない
        Card::factory()->for($user)->create(['next_review_at' => now()]);
        Card::factory()->for($user)->create(['next_review_at' => now()->addSecond()]);

        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.due_count', 3);

        $this->actingAs($user)->getJson('/api/v1/reviews/today')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_ステージ別件数と合計が正しく_0件のステージも返る(): void
    {
        $user = User::factory()->create();
        Card::factory()->count(3)->for($user)->create(['review_stage' => 0]);
        Card::factory()->count(2)->for($user)->create(['review_stage' => 2]);
        Card::factory()->for($user)->create(['review_stage' => 5]);

        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.total_cards', 6)
            ->assertJsonPath('data.stage_counts', $this->stageCounts([3, 0, 2, 0, 0, 1]));
    }

    public function test_最近の履歴は新しい順に5件だけ返る(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create(['term' => 'with()']);
        // 古い順に6件作り、期待する並び（新しい順）になるよう先頭に足していく
        $expectedIds = [];
        for ($daysAgo = 6; $daysAgo >= 1; $daysAgo--) {
            $reviewLog = $this->createReviewLog($user, $card, now()->subDays($daysAgo));
            array_unshift($expectedIds, $reviewLog->id);
        }
        // いちばん古い6件目は返らない
        array_pop($expectedIds);

        $response = $this->actingAs($user)->getJson(self::URL)->assertOk();

        $this->assertSame($expectedIds, $response->json('data.recent_reviews.*.id'));
        // 1件の形は、履歴の一覧（GET /api/v1/reviews/logs）とまったく同じになる
        $logs = $this->actingAs($user)->getJson('/api/v1/reviews/logs?per_page=5')->assertOk();
        $this->assertSame($logs->json('data'), $response->json('data.recent_reviews'));
    }

    public function test_ゲストの残り回数は_meと同じ値になる(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);
        $guest->aiUsageLogs()->create(['action_type' => 'grade']);

        $this->actingAs($guest)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.remaining_ai_uses', 2);

        $this->actingAs($guest)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.remaining_ai_uses', 2);
    }

    public function test_他人のカードと履歴は数えない(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $othersCard = Card::factory()->for($otherUser)->due()->create();
        $this->createReviewLog($otherUser, $othersCard, now());

        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.due_count', 0)
            ->assertJsonPath('data.total_cards', 0)
            ->assertJsonPath('data.stage_counts', $this->stageCounts([0, 0, 0, 0, 0, 0]))
            ->assertJsonPath('data.recent_reviews', []);
    }

    public function test_未ログインなら401になる(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    /**
     * Stage 0〜5 の件数を順に渡すと、期待する stage_counts の形にして返す
     *
     * @param  array<int, int>  $counts
     * @return array<int, array{stage: int, count: int}>
     */
    private function stageCounts(array $counts): array
    {
        $stageCounts = [];
        foreach ($counts as $stage => $count) {
            $stageCounts[] = ['stage' => $stage, 'count' => $count];
        }

        return $stageCounts;
    }

    /**
     * 復習履歴を1件作る
     */
    private function createReviewLog(User $user, Card $card, CarbonInterface $reviewedAt): ReviewLog
    {
        $reviewLog = new ReviewLog([
            'question_mode' => 'term_to_explain',
            'user_answer' => 'テスト用の回答',
            'ai_rating' => 'perfect',
            'ai_feedback' => 'テスト用のフィードバック',
            'stage_before' => 0,
            'stage_after' => 1,
            'reviewed_at' => $reviewedAt,
        ]);
        // user_id と card_id は一括代入の対象外なので、1つずつ入れる
        $reviewLog->user_id = $user->id;
        $reviewLog->card_id = $card->id;
        $reviewLog->save();

        return $reviewLog;
    }
}
