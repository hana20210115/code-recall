<?php

namespace Tests\Feature\Tag;

use App\Models\Card;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IndexTagTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 指定したタグを付けたカードを、指定した件数だけ作る
     */
    private function createCardsWithTag(User $user, Tag $tag, int $count): void
    {
        for ($number = 1; $number <= $count; $number++) {
            $card = Card::factory()->for($user)->create();
            $card->tags()->attach($tag->id);
        }
    }

    public function test_自分のタグだけを名前順に紐付くカード数付きで返す(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        // 名前順と作成順がずれるよう、あえて c → a → b の順に作る
        $tagC = Tag::factory()->for($user)->create(['name' => 'c-タグ']);
        $tagA = Tag::factory()->for($user)->create(['name' => 'a-タグ']);
        $tagB = Tag::factory()->for($user)->create(['name' => 'b-タグ']);
        $this->createCardsWithTag($user, $tagA, 2);
        $this->createCardsWithTag($user, $tagB, 1);
        // tagC はどのカードにも付いていない（0件）

        // 他人が「同じ名前のタグ」をカードに付けていても、自分のタグの一覧にも cards_count にも影響しない
        $otherUsersTag = Tag::factory()->for($otherUser)->create(['name' => 'a-タグ']);
        $this->createCardsWithTag($otherUser, $otherUsersTag, 3);

        $response = $this->actingAs($user)->getJson('/api/v1/tags');

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    ['id' => $tagA->id, 'name' => 'a-タグ', 'cards_count' => 2],
                    ['id' => $tagB->id, 'name' => 'b-タグ', 'cards_count' => 1],
                    ['id' => $tagC->id, 'name' => 'c-タグ', 'cards_count' => 0],
                ],
            ]);
    }

    public function test_タグが1つもないときは空の一覧を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/tags');

        $response->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_タグが増えてもクエリの回数は変わらない(): void
    {
        $user = User::factory()->create();
        $firstTag = Tag::factory()->for($user)->create();
        $this->createCardsWithTag($user, $firstTag, 1);

        // タグ1つのときに発行される SQL の回数を数える
        DB::enableQueryLog();
        $this->actingAs($user)->getJson('/api/v1/tags')->assertOk();
        $queryCountWithOneTag = count(DB::getQueryLog());

        // タグを5つ（それぞれカード付き）に増やす
        for ($number = 2; $number <= 5; $number++) {
            $tag = Tag::factory()->for($user)->create();
            $this->createCardsWithTag($user, $tag, 1);
        }

        // タグ作成の SQL を数えないよう、記録を空にしてからもう一度数える
        DB::flushQueryLog();
        $response = $this->actingAs($user)->getJson('/api/v1/tags')->assertOk()->assertJsonCount(5, 'data');
        $queryCountWithFiveTags = count(DB::getQueryLog());

        // withCount('cards') でまとめて数えていれば、タグが増えても SQL の回数は同じになる
        $this->assertSame($queryCountWithOneTag, $queryCountWithFiveTags);
        // TagResource は数えていないと cards_count を省くので、全タグに入っていることも確かめる
        foreach ($response->json('data') as $tagJson) {
            $this->assertSame(1, $tagJson['cards_count']);
        }
    }

    public function test_未ログインなら401を返す(): void
    {
        $response = $this->getJson('/api/v1/tags');

        $response->assertUnauthorized();
    }
}
