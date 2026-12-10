<?php

namespace Tests\Feature;

use App\Actions\SeedPresetCardsAction;
use App\Models\Card;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeedPresetCardsActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 日時を正確に比べられるよう、テスト中の時刻を秒単位で固定する（DB の TIMESTAMP は秒まで）
        $this->freezeSecond();
    }

    /**
     * テスト側でも JSON を読み込み、期待値として使う
     *
     * @return array<int, array<string, mixed>>
     */
    private function presetCards(): array
    {
        $json = file_get_contents(database_path('data/preset_cards.json'));

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_通常登録では12件がステージ0・翌日期限で作られる(): void
    {
        $user = User::factory()->create();

        app(SeedPresetCardsAction::class)->execute($user);

        $cards = $user->cards()->get();
        $this->assertCount(12, $cards);

        foreach ($cards as $card) {
            $this->assertSame(0, $card->review_stage);
            $this->assertNull($card->last_reviewed_at);
            $this->assertTrue($card->next_review_at->equalTo(now()->addDay()));
        }
    }

    public function test_プリセットの内容がそのままカードに保存される(): void
    {
        $user = User::factory()->create();
        $presetCards = $this->presetCards();

        app(SeedPresetCardsAction::class)->execute($user);

        // 用語の一覧が JSON と同じ順番で一致する
        $terms = $user->cards()->orderBy('id')->pluck('term')->all();
        $this->assertSame(array_column($presetCards, 'term'), $terms);

        // 1件目は7項目すべてが JSON と完全に一致する（改行も含めて）
        $first = $user->cards()->orderBy('id')->first();
        $this->assertSame($presetCards[0]['term'], $first->term);
        $this->assertSame($presetCards[0]['plain_summary'], $first->plain_summary);
        $this->assertSame($presetCards[0]['usage_context'], $first->usage_context);
        $this->assertSame($presetCards[0]['pitfall'], $first->pitfall);
        $this->assertSame($presetCards[0]['category'], $first->category);
        $this->assertSame($presetCards[0]['code_example'], $first->code_example);
        $this->assertSame($presetCards[0]['code_explanation'], $first->code_explanation);
    }

    public function test_タグが重複なく作られカードに正しく紐付く(): void
    {
        $user = User::factory()->create();
        $presetCards = $this->presetCards();

        app(SeedPresetCardsAction::class)->execute($user);

        // JSON に出てくるタグの種類数と、ユーザーのタグ数が一致する（8種類）
        $tagNames = [];
        $tagTotal = 0;
        foreach ($presetCards as $presetCard) {
            foreach ($presetCard['tags'] as $tagName) {
                $tagNames[] = $tagName;
                $tagTotal = $tagTotal + 1;
            }
        }
        $this->assertCount(count(array_unique($tagNames)), $user->tags()->get());
        $this->assertSame(8, $user->tags()->count());

        // with() のカードには「Eloquent」「性能」が付いている
        $withCard = $user->cards()->where('term', 'with()')->first();
        $this->assertEqualsCanonicalizing(['Eloquent', '性能'], $withCard->tags->pluck('name')->all());

        // 中間テーブルの行数が JSON のタグ総数（17）と一致する
        $this->assertSame($tagTotal, DB::table('card_tag')->count());
        $this->assertSame(17, $tagTotal);
    }

    public function test_ゲスト用に指定件数だけ先頭から期限切れになる(): void
    {
        $user = User::factory()->create();
        $presetCards = $this->presetCards();

        app(SeedPresetCardsAction::class)->execute($user, 3);

        $dueCards = $user->cards()->where('next_review_at', '<=', now())->orderBy('id')->get();
        $futureCards = $user->cards()->where('next_review_at', '>', now())->get();

        $this->assertCount(3, $dueCards);
        $this->assertCount(9, $futureCards);

        // 期限切れの3件は JSON の先頭3件
        $expectedTerms = [
            $presetCards[0]['term'],
            $presetCards[1]['term'],
            $presetCards[2]['term'],
        ];
        $this->assertSame($expectedTerms, $dueCards->pluck('term')->all());

        foreach ($dueCards as $card) {
            $this->assertTrue($card->next_review_at->equalTo(now()->subDay()));
        }
    }

    public function test_全件を期限切れにできる(): void
    {
        $user = User::factory()->create();

        app(SeedPresetCardsAction::class)->execute($user, 12);

        $this->assertSame(12, $user->cards()->where('next_review_at', '<=', now())->count());
    }

    public function test_ユーザーごとにカードとタグが分かれて作られる(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        app(SeedPresetCardsAction::class)->execute($userA);
        app(SeedPresetCardsAction::class)->execute($userB);

        $this->assertSame(12, $userA->cards()->count());
        $this->assertSame(12, $userB->cards()->count());
        $this->assertSame(8, $userA->tags()->count());
        $this->assertSame(8, $userB->tags()->count());

        // A のカードに付いているタグは、すべて A のもの（他人のタグが混ざらない）
        $cardsOfA = Card::with('tags')->where('user_id', $userA->id)->get();
        foreach ($cardsOfA as $card) {
            foreach ($card->tags as $tag) {
                $this->assertSame($userA->id, $tag->user_id);
            }
        }
    }
}
