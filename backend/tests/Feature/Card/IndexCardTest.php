<?php

namespace Tests\Feature\Card;

use App\Models\Card;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IndexCardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * カードを1件作る。
     *
     * Factory は英語のランダムな文章で項目を埋めるため、検索キーワードがたまたま入ってテストが不安定になる。
     * それを防ぐため、検索対象の項目は日本語の決まった文字列で埋めてから、指定した項目だけを上書きする。
     *
     * @param  array<string, mixed>  $attributes  上書きしたい項目（例：['term' => 'with()']）
     */
    private function createCard(User $user, array $attributes = []): Card
    {
        $defaultAttributes = [
            'term' => '用語',
            'plain_summary' => '一言訳',
            'usage_context' => '使う場面',
            'pitfall' => 'よくある罠',
            'category' => 'other',
            'review_stage' => 0,
        ];

        return Card::factory()->for($user)->create(array_merge($defaultAttributes, $attributes));
    }

    /**
     * カードにタグを付ける（同じユーザーに同じ名前のタグがあれば使い回す）
     */
    private function attachTag(Card $card, string $tagName): Tag
    {
        // user_id は一括代入の対象外なので、ユーザーのリレーション経由で作る（user_id が自動で入る）
        $tag = $card->user->tags()->firstOrCreate(['name' => $tagName]);
        $card->tags()->attach($tag->id);

        return $tag;
    }

    /**
     * レスポンスに含まれるカードの term だけを並べて取り出す
     *
     * @return array<int, string>
     */
    private function termsOf(TestResponse $response): array
    {
        return collect($response->json('data'))->pluck('term')->all();
    }

    // ---------------------------------------------------------------
    // 基本の形
    // ---------------------------------------------------------------

    public function test_自分のカードだけを新しい順にタグ付きで返す(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $firstCard = $this->createCard($user, ['term' => '1件目']);
        $secondCard = $this->createCard($user, ['term' => '2件目']);
        $thirdCard = $this->createCard($user, ['term' => '3件目']);
        $tag = $this->attachTag($secondCard, '設計');
        $this->createCard($otherUser, ['term' => '他人のカード1']);
        $this->createCard($otherUser, ['term' => '他人のカード2']);

        $response = $this->actingAs($user)->getJson('/api/v1/cards');

        $response->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta'])
            ->assertJsonPath('meta.total', 3)
            ->assertJsonMissingPath('data.0.user_id');
        // 作った順の逆（id の大きい順）に並んでいる
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$thirdCard->id, $secondCard->id, $firstCard->id], $ids);
        // 一覧でもタグが入っている
        $response->assertJsonPath('data.1.tags', [['id' => $tag->id, 'name' => '設計']])
            ->assertJsonPath('data.0.tags', []);
    }

    public function test_カードが1件もないときは空の一覧を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/cards');

        $response->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    // ---------------------------------------------------------------
    // キーワード検索（q）
    // ---------------------------------------------------------------

    public function test_キーワードは用語_一言訳_使う場面のどれかに含まれていればヒットする(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['term' => '用語に検索語あり']);
        $this->createCard($user, ['term' => '一言訳ヒット', 'plain_summary' => '一言訳に検索語あり']);
        $this->createCard($user, ['term' => '使う場面ヒット', 'usage_context' => '使う場面に検索語あり']);
        $this->createCard($user, ['term' => 'どこにもない']);
        // 罠（pitfall）は検索の対象外
        $this->createCard($user, ['term' => '罠だけにある', 'pitfall' => '罠に検索語あり']);

        $response = $this->actingAs($user)->getJson('/api/v1/cards?q=検索語');

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            ['用語に検索語あり', '一言訳ヒット', '使う場面ヒット'],
            $this->termsOf($response),
        );
    }

    public function test_キーワード検索でも他人のカードは混ざらない(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createCard($user, ['term' => '自分の検索語カード']);
        // 一言訳・使う場面にも入れて、orWhere のどの条件でも他人のカードが混ざらないことを確かめる
        $this->createCard($otherUser, [
            'term' => '他人の検索語カード',
            'plain_summary' => '検索語',
            'usage_context' => '検索語',
        ]);

        $response = $this->actingAs($user)->getJson('/api/v1/cards?q=検索語');

        $response->assertOk();
        $this->assertSame(['自分の検索語カード'], $this->termsOf($response));
    }

    public function test_キーワードは大文字小文字を区別せずにヒットする(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['term' => 'Route::get()']);

        $response = $this->actingAs($user)->getJson('/api/v1/cards?q=route');

        $response->assertOk();
        $this->assertSame(['Route::get()'], $this->termsOf($response));
    }

    public function test_キーワードのパーセントやアンダースコアはただの文字として検索される(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['term' => '100%']);
        $this->createCard($user, ['term' => '100点']);
        $this->createCard($user, ['term' => 'user_id']);
        $this->createCard($user, ['term' => 'userXid']);

        // % がエスケープされていなければ「何でも一致」になり、4件すべてがヒットしてしまう
        $percentResponse = $this->actingAs($user)->getJson('/api/v1/cards?'.http_build_query(['q' => '%']));
        $this->assertSame(['100%'], $this->termsOf($percentResponse));

        // _ がエスケープされていなければ「どれか1文字」になり、userXid もヒットしてしまう
        $underscoreResponse = $this->actingAs($user)->getJson('/api/v1/cards?'.http_build_query(['q' => 'user_id']));
        $this->assertSame(['user_id'], $this->termsOf($underscoreResponse));
    }

    // ---------------------------------------------------------------
    // 絞り込み
    // ---------------------------------------------------------------

    public function test_カテゴリで絞り込める(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['term' => 'React のカード', 'category' => 'react']);
        $this->createCard($user, ['term' => 'Laravel のカード', 'category' => 'laravel']);

        $response = $this->actingAs($user)->getJson('/api/v1/cards?category=react');

        $response->assertOk();
        $this->assertSame(['React のカード'], $this->termsOf($response));
    }

    public function test_タグで絞り込める(): void
    {
        $user = User::factory()->create();
        $designCard = $this->createCard($user, ['term' => '設計タグのカード']);
        $designTag = $this->attachTag($designCard, '設計');
        $performanceCard = $this->createCard($user, ['term' => '性能タグのカード']);
        $this->attachTag($performanceCard, '性能');
        $this->createCard($user, ['term' => 'タグなしのカード']);

        $response = $this->actingAs($user)->getJson("/api/v1/cards?tag_id={$designTag->id}");

        $response->assertOk();
        $this->assertSame(['設計タグのカード'], $this->termsOf($response));
    }

    public function test_ステージで絞り込める(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['term' => 'ステージ2のカード', 'review_stage' => 2]);
        $this->createCard($user, ['term' => 'ステージ5のカード', 'review_stage' => 5]);

        $response = $this->actingAs($user)->getJson('/api/v1/cards?stage=5');

        $response->assertOk();
        $this->assertSame(['ステージ5のカード'], $this->termsOf($response));
    }

    public function test_ステージ0でも絞り込める(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['term' => 'ステージ0のカード', 'review_stage' => 0]);
        $this->createCard($user, ['term' => 'ステージ2のカード', 'review_stage' => 2]);

        // 0 は PHP では「偽」と判定される値なので、isset() で確かめていないと絞り込みが無視されてしまう
        $response = $this->actingAs($user)->getJson('/api/v1/cards?stage=0');

        $response->assertOk();
        $this->assertSame(['ステージ0のカード'], $this->termsOf($response));
    }

    public function test_複数の条件を組み合わせて絞り込める(): void
    {
        $user = User::factory()->create();
        // すべての条件に合うカード
        $targetCard = $this->createCard($user, ['term' => '全部に合う検索語', 'category' => 'react', 'review_stage' => 1]);
        $tag = $this->attachTag($targetCard, '設計');
        // どれか1つの条件だけ合わないカード
        $wrongKeywordCard = $this->createCard($user, ['term' => 'キーワード違い', 'category' => 'react', 'review_stage' => 1]);
        $this->attachTag($wrongKeywordCard, '設計');
        $wrongCategoryCard = $this->createCard($user, ['term' => 'カテゴリ違いの検索語', 'category' => 'php', 'review_stage' => 1]);
        $this->attachTag($wrongCategoryCard, '設計');
        $this->createCard($user, ['term' => 'タグなしの検索語', 'category' => 'react', 'review_stage' => 1]);
        $wrongStageCard = $this->createCard($user, ['term' => 'ステージ違いの検索語', 'category' => 'react', 'review_stage' => 2]);
        $this->attachTag($wrongStageCard, '設計');

        $query = http_build_query([
            'q' => '検索語',
            'category' => 'react',
            'tag_id' => $tag->id,
            'stage' => 1,
        ]);
        $response = $this->actingAs($user)->getJson('/api/v1/cards?'.$query);

        $response->assertOk();
        $this->assertSame(['全部に合う検索語'], $this->termsOf($response));
    }

    public function test_他人のタグや存在しないタグのidを指定すると0件になる(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createCard($user);
        $otherUsersCard = $this->createCard($otherUser);
        $otherUsersTag = $this->attachTag($otherUsersCard, '他人のタグ');

        $otherTagResponse = $this->actingAs($user)->getJson("/api/v1/cards?tag_id={$otherUsersTag->id}");
        $otherTagResponse->assertOk()
            ->assertJsonPath('meta.total', 0);

        $missingTagResponse = $this->actingAs($user)->getJson('/api/v1/cards?tag_id=999999');
        $missingTagResponse->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_空の検索条件は絞り込みなしとして扱われる(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['review_stage' => 0]);
        $this->createCard($user, ['review_stage' => 3]);

        $response = $this->actingAs($user)->getJson('/api/v1/cards?q=&category=&tag_id=&stage=');

        $response->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    // ---------------------------------------------------------------
    // ページ送り
    // ---------------------------------------------------------------

    public function test_per_page_を省略すると1ページ20件になる(): void
    {
        $user = User::factory()->create();
        for ($number = 1; $number <= 21; $number++) {
            $this->createCard($user, ['term' => "{$number}件目"]);
        }

        $response = $this->actingAs($user)->getJson('/api/v1/cards');

        $response->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_page_で2ページ目を取得できる(): void
    {
        $user = User::factory()->create();
        for ($number = 1; $number <= 21; $number++) {
            $this->createCard($user, ['term' => "{$number}件目"]);
        }

        $response = $this->actingAs($user)->getJson('/api/v1/cards?page=2');

        // 新しい順なので、2ページ目には一番古い「1件目」だけが残る
        $response->assertOk()
            ->assertJsonPath('meta.current_page', 2);
        $this->assertSame(['1件目'], $this->termsOf($response));
    }

    public function test_per_page_で件数を変えられる(): void
    {
        $user = User::factory()->create();
        for ($number = 1; $number <= 51; $number++) {
            $this->createCard($user);
        }

        $this->actingAs($user)->getJson('/api/v1/cards?per_page=5')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5);

        // 上限の50件まで指定できる
        $this->actingAs($user)->getJson('/api/v1/cards?per_page=50')
            ->assertOk()
            ->assertJsonCount(50, 'data')
            ->assertJsonPath('meta.per_page', 50);
    }

    public function test_ページ送りのリンクに検索条件が引き継がれる(): void
    {
        $user = User::factory()->create();
        $this->createCard($user, ['term' => 'kudaki 1']);
        $this->createCard($user, ['term' => 'kudaki 2']);

        $response = $this->actingAs($user)->getJson('/api/v1/cards?q=kudaki&per_page=1');

        $response->assertOk();
        $nextPageUrl = $response->json('links.next');
        $this->assertStringContainsString('q=kudaki', $nextPageUrl);
        $this->assertStringContainsString('per_page=1', $nextPageUrl);
        $this->assertStringContainsString('page=2', $nextPageUrl);
    }

    // ---------------------------------------------------------------
    // 異常系
    // ---------------------------------------------------------------

    public function test_不正な検索条件は422を返す(): void
    {
        $user = User::factory()->create();

        // 「送る検索条件」と「エラーになるはずの項目」の組
        $invalidCases = [
            'カテゴリが一覧にない' => ['query' => ['category' => 'java'], 'field' => 'category'],
            'ステージが5より大きい' => ['query' => ['stage' => 6], 'field' => 'stage'],
            'ステージがマイナス' => ['query' => ['stage' => -1], 'field' => 'stage'],
            '件数が0' => ['query' => ['per_page' => 0], 'field' => 'per_page'],
            '件数が上限の50より大きい' => ['query' => ['per_page' => 51], 'field' => 'per_page'],
            'タグIDが数字でない' => ['query' => ['tag_id' => 'abc'], 'field' => 'tag_id'],
            'ページが0' => ['query' => ['page' => 0], 'field' => 'page'],
            'キーワードが101文字' => ['query' => ['q' => str_repeat('あ', 101)], 'field' => 'q'],
        ];

        foreach ($invalidCases as $caseName => $case) {
            $response = $this->actingAs($user)->getJson('/api/v1/cards?'.http_build_query($case['query']));

            // 失敗したときにどのパターンか分かるよう、メッセージにパターン名を入れる
            $this->assertSame(422, $response->status(), $caseName);
            $this->assertArrayHasKey($case['field'], $response->json('errors'), $caseName);
        }
    }

    public function test_未ログインなら401を返す(): void
    {
        $response = $this->getJson('/api/v1/cards');

        $response->assertUnauthorized();
    }

    // ---------------------------------------------------------------
    // 性能
    // ---------------------------------------------------------------

    public function test_カードが増えてもクエリの回数は変わらない(): void
    {
        $user = User::factory()->create();
        $firstCard = $this->createCard($user);
        $this->attachTag($firstCard, 'タグ1');

        // カード1件のときに発行される SQL の回数を数える
        DB::enableQueryLog();
        $this->actingAs($user)->getJson('/api/v1/cards')->assertOk();
        $queryCountWithOneCard = count(DB::getQueryLog());

        // カードを5件（それぞれタグ付き）に増やす
        for ($number = 2; $number <= 5; $number++) {
            $card = $this->createCard($user);
            $this->attachTag($card, "タグ{$number}");
        }

        // カード作成の SQL を数えないよう、記録を空にしてからもう一度数える
        DB::flushQueryLog();
        $response = $this->actingAs($user)->getJson('/api/v1/cards')->assertOk()->assertJsonCount(5, 'data');
        $queryCountWithFiveCards = count(DB::getQueryLog());

        // with('tags') でまとめて読み込んでいれば、件数が増えても SQL の回数は同じになる
        // （N+1 が起きていると、カード1件ごとにタグの SQL が増える）
        $this->assertSame($queryCountWithOneCard, $queryCountWithFiveCards);

        // CardResource はタグを読み込んでいないと tags を省くので、SQL が増えない代わりにタグが消える。
        // with('tags') を外したことに気付けるよう、全カードにタグが入っていることも確かめる
        foreach ($response->json('data') as $cardJson) {
            $this->assertCount(1, $cardJson['tags']);
        }
    }
}
