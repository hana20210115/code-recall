<?php

namespace Tests\Feature;

use App\Actions\ListTodayReviewsAction;
use App\Models\Card;
use App\Models\User;
use App\Services\GeminiClient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListTodayReviewsActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * コードがないとみなす値（null・空文字・空白だけ）
     */
    const EMPTY_CODES = [null, '', "  \n "];

    protected function setUp(): void
    {
        parent::setUp();

        // 「ちょうど期限」と「1秒後」を正確に比べられるよう、現在時刻を固定する
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'Asia/Tokyo'));
    }

    // ---------------------------------------------------------------
    // 抽出と並び順
    // ---------------------------------------------------------------

    public function test_期限ちょうどのカードは含まれ_1秒後のカードは含まれない(): void
    {
        $user = User::factory()->create();
        $dueCard = Card::factory()->for($user)->create(['next_review_at' => now()]);
        Card::factory()->for($user)->create(['next_review_at' => now()->addSecond()]);

        $reviews = $this->listReviews($user, GeminiClient::MODE_TERM_TO_EXPLAIN);

        $this->assertSame([$dueCard->id], $this->cardIds($reviews));
    }

    public function test_他のユーザーの期限切れカードは含まれない(): void
    {
        $user = User::factory()->create();
        $ownCard = Card::factory()->for($user)->due()->create();
        Card::factory()->due()->create();

        $reviews = $this->listReviews($user, GeminiClient::MODE_TERM_TO_EXPLAIN);

        $this->assertSame([$ownCard->id], $this->cardIds($reviews));
    }

    public function test_期限の古い順に並び_同じ時刻ならid順になる(): void
    {
        $user = User::factory()->create();
        $first = Card::factory()->for($user)->create(['next_review_at' => now()->subDay()]);
        $second = Card::factory()->for($user)->create(['next_review_at' => now()->subDay()]);
        $oldest = Card::factory()->for($user)->create(['next_review_at' => now()->subDays(3)]);

        $reviews = $this->listReviews($user, GeminiClient::MODE_TERM_TO_EXPLAIN);

        $this->assertSame([$oldest->id, $first->id, $second->id], $this->cardIds($reviews));
    }

    public function test_期限が来たカードがなければ空になる(): void
    {
        $user = User::factory()->create();
        // Factory の初期値は「次回は1日後」
        Card::factory()->for($user)->create();

        $this->assertSame([], $this->listReviews($user, GeminiClient::MODE_TERM_TO_EXPLAIN));
    }

    // ---------------------------------------------------------------
    // 出題モード
    // ---------------------------------------------------------------

    public function test_用語モードなら_コードがあっても全件が用語モードになる(): void
    {
        $user = User::factory()->create();
        Card::factory()->for($user)->due()->create(['code_example' => 'echo 1;']);
        Card::factory()->for($user)->due()->create(['code_example' => null]);

        $reviews = $this->listReviews($user, GeminiClient::MODE_TERM_TO_EXPLAIN);

        $this->assertSame(
            [GeminiClient::MODE_TERM_TO_EXPLAIN, GeminiClient::MODE_TERM_TO_EXPLAIN],
            array_column($reviews, 'question_mode'),
        );
    }

    public function test_コードモードなら_コードなしのカードだけ用語モードになる(): void
    {
        $user = User::factory()->create();
        Card::factory()->for($user)->due()->create(['code_example' => 'echo 1;']);
        foreach (self::EMPTY_CODES as $emptyCode) {
            Card::factory()->for($user)->due()->create(['code_example' => $emptyCode]);
        }

        $reviews = $this->listReviews($user, GeminiClient::MODE_CODE_TO_EXPLAIN);

        $this->assertSame(
            [
                GeminiClient::MODE_CODE_TO_EXPLAIN,
                GeminiClient::MODE_TERM_TO_EXPLAIN,
                GeminiClient::MODE_TERM_TO_EXPLAIN,
                GeminiClient::MODE_TERM_TO_EXPLAIN,
            ],
            array_column($reviews, 'question_mode'),
        );
    }

    public function test_ランダムなら_コードありのカードに両方のモードが出る(): void
    {
        $user = User::factory()->create();
        // 30枚あれば、偶然すべて同じモードになる確率は約5億分の1なので、テストが不安定にならない
        Card::factory()->count(30)->for($user)->due()->create(['code_example' => 'echo 1;']);

        $reviews = $this->listReviews($user, ListTodayReviewsAction::MODE_RANDOM);

        // 重複を除くと、ちょうど2種類だけになる（random のまま返っていないことも確かめられる）
        // array_unique は元の添字（0 と 2 など）を残すので、array_values で 0 から振り直してから比べる
        $modes = array_values(array_unique(array_column($reviews, 'question_mode')));
        $this->assertCount(30, $reviews);
        $this->assertEqualsCanonicalizing(
            [GeminiClient::MODE_TERM_TO_EXPLAIN, GeminiClient::MODE_CODE_TO_EXPLAIN],
            $modes,
        );
    }

    public function test_ランダムでも_コードなしのカードは必ず用語モードになる(): void
    {
        $user = User::factory()->create();
        foreach (self::EMPTY_CODES as $emptyCode) {
            // 偶然用語モードが選ばれただけで通らないよう、10枚ずつ作る
            Card::factory()->count(10)->for($user)->due()->create(['code_example' => $emptyCode]);
        }

        $reviews = $this->listReviews($user, ListTodayReviewsAction::MODE_RANDOM);

        $this->assertCount(30, $reviews);
        $this->assertSame(
            [GeminiClient::MODE_TERM_TO_EXPLAIN],
            array_values(array_unique(array_column($reviews, 'question_mode'))),
        );
    }

    /**
     * @return array<int, array{card: Card, question_mode: string}>
     */
    private function listReviews(User $user, string $mode): array
    {
        return app(ListTodayReviewsAction::class)->execute($user, $mode);
    }

    /**
     * 結果からカードの id だけを、並び順のまま取り出す
     *
     * @param  array<int, array{card: Card, question_mode: string}>  $reviews
     * @return array<int, int>
     */
    private function cardIds(array $reviews): array
    {
        $ids = [];
        foreach ($reviews as $review) {
            $ids[] = $review['card']->id;
        }

        return $ids;
    }
}
