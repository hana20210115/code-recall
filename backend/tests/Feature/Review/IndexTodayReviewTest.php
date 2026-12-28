<?php

namespace Tests\Feature\Review;

use App\Models\Card;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/v1/reviews/today のテスト。
 *
 * 期限の境界や並び順の細かい確認は ListTodayReviewsActionTest で行い、ここでは API としての動きを確かめる。
 */
class IndexTodayReviewTest extends TestCase
{
    use RefreshDatabase;

    const URL = '/api/v1/reviews/today';

    // ---------------------------------------------------------------
    // 出題モードとレスポンスの形
    // ---------------------------------------------------------------

    public function test_modeを省略すると用語モードになり_問題に必要な項目だけを返す(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user, code: 'echo 1;');

        // assertExactJson は余分な項目があっても失敗するので、正解（一言訳など）が混ざらないことも確かめられる
        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['data' => [$this->termQuestion($card)]]);
    }

    public function test_modeを空で送っても省略と同じ結果になる(): void
    {
        $user = User::factory()->create();
        $card = $this->createDueCard($user, code: 'echo 1;');

        $this->actingAs($user)->getJson(self::URL.'?mode=')
            ->assertOk()
            ->assertExactJson(['data' => [$this->termQuestion($card)]]);
    }

    public function test_コードモードなら_コードありはコードだけ_コードなしは用語だけを返す(): void
    {
        $user = User::factory()->create();
        $cardWithCode = $this->createDueCard($user, code: 'echo 1;');
        $cardWithoutCode = $this->createDueCard($user, code: null);

        $this->actingAs($user)->getJson(self::URL.'?mode=code_to_explain')
            ->assertOk()
            ->assertExactJson(['data' => [
                $this->codeQuestion($cardWithCode),
                $this->termQuestion($cardWithoutCode),
            ]]);
    }

    public function test_ランダムなら_選ばれたモードに合う項目だけを返す(): void
    {
        $user = User::factory()->create();
        $cards = [];
        for ($i = 0; $i < 10; $i++) {
            $cards[] = $this->createDueCard($user, code: 'echo 1;');
        }

        $response = $this->actingAs($user)->getJson(self::URL.'?mode=random')
            ->assertOk()
            ->assertJsonCount(10, 'data');

        // どちらのモードになるかは毎回変わるので、返ってきたモードに合わせて期待する形を選ぶ
        foreach ($response->json('data') as $index => $question) {
            if ($question['question_mode'] === 'code_to_explain') {
                $expected = $this->codeQuestion($cards[$index]);
            } else {
                $expected = $this->termQuestion($cards[$index]);
            }

            $this->assertSame($expected, $question);
        }
    }

    // ---------------------------------------------------------------
    // 対象のカード
    // ---------------------------------------------------------------

    public function test_期限前のカードと他人のカードは返さず_対象がなければ空になる(): void
    {
        $user = User::factory()->create();
        // Factory の初期値は「次回は1日後」なので期限前
        Card::factory()->for($user)->create();
        Card::factory()->due()->create();

        $this->actingAs($user)->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    // ---------------------------------------------------------------
    // 入力チェックと認証
    // ---------------------------------------------------------------

    public function test_modeが3種類以外なら422になる(): void
    {
        $user = User::factory()->create();

        // 知らない値と、配列で送られた場合
        foreach (['?mode=unknown', '?mode[]=random'] as $query) {
            $this->actingAs($user)->getJson(self::URL.$query)
                ->assertStatus(422)
                ->assertJsonValidationErrors('mode');
        }
    }

    public function test_未ログインなら401になる(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    /**
     * 復習期限が来ているカードを1枚作る
     */
    private function createDueCard(User $user, ?string $code): Card
    {
        return Card::factory()->for($user)->due()->create([
            'category' => 'laravel',
            'review_stage' => 2,
            'code_example' => $code,
        ]);
    }

    /**
     * 「用語から説明」で出題されたときに期待する JSON
     *
     * @return array<string, mixed>
     */
    private function termQuestion(Card $card): array
    {
        return [
            'id' => $card->id,
            'question_mode' => 'term_to_explain',
            'category' => 'laravel',
            'review_stage' => 2,
            'term' => $card->term,
            'code_example' => null,
        ];
    }

    /**
     * 「コード読解」で出題されたときに期待する JSON
     *
     * @return array<string, mixed>
     */
    private function codeQuestion(Card $card): array
    {
        return [
            'id' => $card->id,
            'question_mode' => 'code_to_explain',
            'category' => 'laravel',
            'review_stage' => 2,
            'term' => null,
            'code_example' => $card->code_example,
        ];
    }
}
