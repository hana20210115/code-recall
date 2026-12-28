<?php

namespace Tests\Feature\Review;

use App\Models\Card;
use App\Models\ReviewLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET /api/v1/reviews/logs のテスト。
 */
class IndexReviewLogTest extends TestCase
{
    use RefreshDatabase;

    const URL = '/api/v1/reviews/logs';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Tokyo'));
    }

    public function test_履歴を決まった形で返す(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create(['term' => 'with()']);
        $reviewLog = $this->createReviewLog($user, $card, now());

        $response = $this->actingAs($user)->getJson(self::URL);

        // data は余分な項目があっても失敗する（user_id やカードの正解が混ざらないことも確かめられる）
        $response->assertOk()
            ->assertJsonPath('data', [
                [
                    'id' => $reviewLog->id,
                    'question_mode' => 'term_to_explain',
                    'user_answer' => 'テスト用の回答',
                    'ai_rating' => 'perfect',
                    'ai_feedback' => 'テスト用のフィードバック',
                    'stage_before' => 0,
                    'stage_after' => 1,
                    'reviewed_at' => '2026-12-18T01:00:00+00:00',
                    'card' => ['id' => $card->id, 'term' => 'with()'],
                ],
            ])
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    }

    public function test_新しい順に並び_同じ日時ならidの大きい順になる(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();
        $newest = $this->createReviewLog($user, $card, now());
        $sameTimeFirst = $this->createReviewLog($user, $card, now()->subDay());
        $sameTimeSecond = $this->createReviewLog($user, $card, now()->subDay());
        $oldest = $this->createReviewLog($user, $card, now()->subDays(3));

        $response = $this->actingAs($user)->getJson(self::URL)->assertOk();

        $this->assertSame(
            [$newest->id, $sameTimeSecond->id, $sameTimeFirst->id, $oldest->id],
            $response->json('data.*.id'),
        );
    }

    public function test_他人の履歴は入らず_自分の履歴がなければ空になる(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createReviewLog($otherUser, Card::factory()->for($otherUser)->create(), now());

        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_省略時は20件ずつに分かれ_2ページ目に残りが出る(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();
        for ($i = 0; $i < 21; $i++) {
            $this->createReviewLog($user, $card, now()->subMinutes($i));
        }

        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.last_page', 2);

        $this->actingAs($user)->getJson(self::URL.'?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_件数とページ番号は範囲内なら使え_範囲外なら422になる(): void
    {
        $user = User::factory()->create();

        foreach ([1, 50] as $perPage) {
            $this->actingAs($user)->getJson(self::URL.'?per_page='.$perPage)
                ->assertOk()
                ->assertJsonPath('meta.per_page', $perPage);
        }

        foreach ([0, 51] as $perPage) {
            $this->actingAs($user)->getJson(self::URL.'?per_page='.$perPage)
                ->assertStatus(422)
                ->assertJsonValidationErrors('per_page');
        }

        $this->actingAs($user)->getJson(self::URL.'?page=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors('page');
    }

    public function test_履歴が増えても_sqlの回数は増えない(): void
    {
        $user = User::factory()->create();
        $this->createReviewLog($user, Card::factory()->for($user)->create(), now());
        $queryCountWithOneLog = $this->countQueries($user);

        // 同じカードだと N+1 があっても見逃すおそれがあるので、別々のカードの履歴を足す
        for ($i = 0; $i < 5; $i++) {
            $this->createReviewLog($user, Card::factory()->for($user)->create(), now());
        }

        $this->assertSame($queryCountWithOneLog, $this->countQueries($user));
    }

    public function test_未ログインなら401になる(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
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

    /**
     * 一覧を1回取得する間に発行された SQL の回数を数える
     */
    private function countQueries(User $user): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->getJson(self::URL)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
