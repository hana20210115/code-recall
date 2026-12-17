<?php

namespace Tests\Feature\Tag;

use App\Models\Card;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_自分のタグを削除すると204を返しデータベースから消える(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->for($user)->create();

        $response = $this->actingAs($user)->deleteJson("/api/v1/tags/{$tag->id}");

        $response->assertNoContent();
        $this->assertModelMissing($tag);
    }

    public function test_タグを削除してもカードは残り紐付けだけが外れる(): void
    {
        $user = User::factory()->create();
        $deletingTag = Tag::factory()->for($user)->create(['name' => '消すタグ']);
        $remainingTag = Tag::factory()->for($user)->create(['name' => '残るタグ']);
        $firstCard = Card::factory()->for($user)->create();
        $secondCard = Card::factory()->for($user)->create();
        $firstCard->tags()->attach([$deletingTag->id, $remainingTag->id]);
        $secondCard->tags()->attach($deletingTag->id);

        $this->actingAs($user)->deleteJson("/api/v1/tags/{$deletingTag->id}")->assertNoContent();

        // カードは2件とも残る
        $this->assertModelExists($firstCard);
        $this->assertModelExists($secondCard);
        // 消したタグとの紐付けだけが外れる
        $this->assertDatabaseMissing('card_tag', ['tag_id' => $deletingTag->id]);
        // 同じカードに付いていた別のタグは、そのまま残る
        $this->assertSame(['残るタグ'], $firstCard->tags()->pluck('name')->all());
        $this->assertSame(0, $secondCard->tags()->count());
    }

    public function test_他人のタグは403を返し削除されない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $tag = Tag::factory()->for($owner)->create();
        $card = Card::factory()->for($owner)->create();
        $card->tags()->attach($tag->id);

        $response = $this->actingAs($otherUser)->deleteJson("/api/v1/tags/{$tag->id}");

        $response->assertForbidden();
        $this->assertModelExists($tag);
        // 持ち主のカードとの紐付けも、そのまま残る
        $this->assertDatabaseHas('card_tag', [
            'card_id' => $card->id,
            'tag_id' => $tag->id,
        ]);
    }

    public function test_存在しないタグは404を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->deleteJson('/api/v1/tags/999999');

        $response->assertNotFound();
    }

    public function test_未ログインなら401を返し削除されない(): void
    {
        $tag = Tag::factory()->create();

        $response = $this->deleteJson("/api/v1/tags/{$tag->id}");

        $response->assertUnauthorized();
        $this->assertModelExists($tag);
    }
}
