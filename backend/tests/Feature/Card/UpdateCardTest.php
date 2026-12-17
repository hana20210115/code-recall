<?php

namespace Tests\Feature\Card;

use App\Actions\SyncCardTagsAction;
use App\Models\Card;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class UpdateCardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 必須項目だけを入れた、正しいリクエスト本文
     *
     * @return array<string, mixed>
     */
    private function requiredPayload(): array
    {
        return [
            'term' => '更新後の用語',
            'plain_summary' => '更新後の一言訳',
            'usage_context' => '更新後の使う場面',
            'category' => 'react',
        ];
    }

    /**
     * 指定したユーザーのカードを、タグ名を付けた状態で作る
     *
     * @param  array<int, string>  $tagNames
     */
    private function createCardWithTags(User $user, array $tagNames): Card
    {
        $card = Card::factory()->for($user)->create();
        foreach ($tagNames as $tagName) {
            $tag = Tag::factory()->for($user)->create(['name' => $tagName]);
            $card->tags()->attach($tag->id);
        }

        return $card;
    }

    // ---------------------------------------------------------------
    // 正常系
    // ---------------------------------------------------------------

    public function test_自分のカードを更新すると200で更新後の内容を返す(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create(['category' => 'laravel']);

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", [
            'term' => '更新後の用語',
            'plain_summary' => '更新後の一言訳',
            'usage_context' => '更新後の使う場面',
            'pitfall' => '更新後の罠',
            'category' => 'react',
            'code_example' => 'const x = 1;',
            'code_explanation' => '1行目: 更新後の解説',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $card->id)
            ->assertJsonPath('data.term', '更新後の用語')
            ->assertJsonPath('data.plain_summary', '更新後の一言訳')
            ->assertJsonPath('data.usage_context', '更新後の使う場面')
            ->assertJsonPath('data.pitfall', '更新後の罠')
            ->assertJsonPath('data.category', 'react')
            ->assertJsonPath('data.code_example', 'const x = 1;')
            ->assertJsonPath('data.code_explanation', '1行目: 更新後の解説');

        // データベースの中身も書き換わっている
        $card->refresh();
        $this->assertSame('更新後の用語', $card->term);
        $this->assertSame('react', $card->category);
        $this->assertSame('1行目: 更新後の解説', $card->code_explanation);
    }

    public function test_送ったタグ名の一覧と同じ状態にそろう(): void
    {
        $user = User::factory()->create();
        $card = $this->createCardWithTags($user, ['タグA', 'タグB']);
        $tagA = $user->tags()->where('name', 'タグA')->firstOrFail();
        $tagB = $user->tags()->where('name', 'タグB')->firstOrFail();
        $payload = $this->requiredPayload();
        $payload['tags'] = ['タグB', 'タグC'];

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", $payload);

        $response->assertOk();
        $this->assertEqualsCanonicalizing(['タグB', 'タグC'], $card->tags()->pluck('name')->all());
        // タグB は作り直されず、同じ ID のまま付いている
        $this->assertTrue($card->tags()->whereKey($tagB->id)->exists());
        // タグA はカードから外れるだけで、タグ自体は残る
        $this->assertModelExists($tagA);
    }

    public function test_tags_を省略するとタグがすべて外れる(): void
    {
        $user = User::factory()->create();
        $card = $this->createCardWithTags($user, ['タグA']);

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", $this->requiredPayload());

        $response->assertOk()
            ->assertJsonPath('data.tags', []);
        $this->assertSame(0, $card->tags()->count());
    }

    public function test_tags_が_null_ならタグがすべて外れる(): void
    {
        $user = User::factory()->create();
        $card = $this->createCardWithTags($user, ['タグA']);
        $payload = $this->requiredPayload();
        $payload['tags'] = null;

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", $payload);

        $response->assertOk()
            ->assertJsonPath('data.tags', []);
        $this->assertSame(0, $card->tags()->count());
    }

    public function test_tags_が空配列ならタグがすべて外れる(): void
    {
        $user = User::factory()->create();
        $card = $this->createCardWithTags($user, ['タグA']);
        $payload = $this->requiredPayload();
        $payload['tags'] = [];

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", $payload);

        $response->assertOk()
            ->assertJsonPath('data.tags', []);
        $this->assertSame(0, $card->tags()->count());
    }

    public function test_任意項目を省略するとnullになる(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create([
            'pitfall' => '元の罠',
            'code_example' => '元のコード',
            'code_explanation' => '元の解説',
        ]);

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", $this->requiredPayload());

        $response->assertOk()
            ->assertJsonPath('data.pitfall', null)
            ->assertJsonPath('data.code_example', null)
            ->assertJsonPath('data.code_explanation', null);
        $card->refresh();
        $this->assertNull($card->pitfall);
        $this->assertNull($card->code_example);
        $this->assertNull($card->code_explanation);
    }

    public function test_ステージと復習日時は送っても変わらない(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create([
            'review_stage' => 3,
            'next_review_at' => now()->addDays(14),
            'last_reviewed_at' => now()->subDays(7),
        ]);
        $payload = $this->requiredPayload();
        $payload['review_stage'] = 5;
        $payload['next_review_at'] = '2099-01-01T00:00:00+00:00';
        $payload['last_reviewed_at'] = '2099-01-01T00:00:00+00:00';

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", $payload);

        $response->assertOk()
            ->assertJsonPath('data.review_stage', 3)
            ->assertJsonPath('data.next_review_at', now()->addDays(14)->toIso8601String())
            ->assertJsonPath('data.last_reviewed_at', now()->subDays(7)->toIso8601String());
    }

    // ---------------------------------------------------------------
    // 異常系
    // ---------------------------------------------------------------

    public function test_他人のカードは403を返し内容もタグも変わらない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $card = $this->createCardWithTags($owner, ['持ち主のタグ']);
        $originalTerm = $card->term;
        $payload = $this->requiredPayload();
        $payload['tags'] = ['勝手に付けるタグ'];

        $response = $this->actingAs($otherUser)->putJson("/api/v1/cards/{$card->id}", $payload);

        $response->assertForbidden();
        $this->assertSame($originalTerm, $card->fresh()->term);
        $this->assertSame(['持ち主のタグ'], $card->tags()->pluck('name')->all());
        // 送られたタグ名で、新しいタグが作られてもいない
        $this->assertSame(0, Tag::where('name', '勝手に付けるタグ')->count());
    }

    public function test_必須項目がないと422を返し内容は変わらない(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();
        $originalTerm = $card->term;

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['term', 'plain_summary', 'usage_context', 'category']);
        $this->assertSame($originalTerm, $card->fresh()->term);
    }

    public function test_存在しないカードは404を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->putJson('/api/v1/cards/999999', $this->requiredPayload());

        $response->assertNotFound();
    }

    public function test_未ログインなら401を返し内容は変わらない(): void
    {
        $card = Card::factory()->create();
        $originalTerm = $card->term;

        $response = $this->putJson("/api/v1/cards/{$card->id}", $this->requiredPayload());

        $response->assertUnauthorized();
        $this->assertSame($originalTerm, $card->fresh()->term);
    }

    // ---------------------------------------------------------------
    // その他
    // ---------------------------------------------------------------

    public function test_タグ同期の途中で失敗するとカードの更新も取り消される(): void
    {
        // タグ付けを担当する SyncCardTagsAction を偽物に差し替え、わざと失敗させる
        $this->mock(SyncCardTagsAction::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')->andThrow(new RuntimeException('タグ付けに失敗しました'));
        });
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();
        $originalTerm = $card->term;

        $response = $this->actingAs($user)->putJson("/api/v1/cards/{$card->id}", $this->requiredPayload());

        $response->assertServerError();
        // トランザクションが取り消されるので、先に書き換えた内容も元に戻っている
        $this->assertSame($originalTerm, $card->fresh()->term);
    }
}
