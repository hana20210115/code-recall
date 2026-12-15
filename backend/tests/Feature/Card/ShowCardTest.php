<?php

namespace Tests\Feature\Card;

use App\Models\Card;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_自分のカードの詳細をタグ付きで返す(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create([
            'term' => 'with()',
            'plain_summary' => '関連する情報を、まとめて先に読み込んでおく',
            'category' => 'laravel',
            'code_example' => '$cards = Card::with(\'tags\')->get();',
            'review_stage' => 2,
            'last_reviewed_at' => null,
        ]);
        $tag = Tag::factory()->for($user)->create(['name' => '性能']);
        $card->tags()->attach($tag->id);

        $response = $this->actingAs($user)->getJson("/api/v1/cards/{$card->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $card->id)
            ->assertJsonPath('data.term', 'with()')
            ->assertJsonPath('data.plain_summary', '関連する情報を、まとめて先に読み込んでおく')
            ->assertJsonPath('data.category', 'laravel')
            ->assertJsonPath('data.code_example', '$cards = Card::with(\'tags\')->get();')
            ->assertJsonPath('data.review_stage', 2)
            ->assertJsonPath('data.next_review_at', $card->next_review_at->toIso8601String())
            ->assertJsonPath('data.last_reviewed_at', null)
            ->assertJsonPath('data.tags', [
                ['id' => $tag->id, 'name' => '性能'],
            ]);
    }

    public function test_タグが付いていないカードは_tags_が空配列になる(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();

        $response = $this->actingAs($user)->getJson("/api/v1/cards/{$card->id}");

        $response->assertOk()
            ->assertJsonPath('data.tags', []);
    }

    public function test_持ち主の_user_id_は返さない(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();

        $response = $this->actingAs($user)->getJson("/api/v1/cards/{$card->id}");

        $response->assertOk()
            ->assertJsonMissingPath('data.user_id');
    }

    public function test_他人のカードは403を返す(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $card = Card::factory()->for($owner)->create();

        $response = $this->actingAs($otherUser)->getJson("/api/v1/cards/{$card->id}");

        $response->assertForbidden()
            ->assertJsonMissingPath('data');
    }

    public function test_存在しないカードは404を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/cards/999999');

        $response->assertNotFound();
    }

    public function test_未ログインなら401を返す(): void
    {
        $card = Card::factory()->create();

        $response = $this->getJson("/api/v1/cards/{$card->id}");

        $response->assertUnauthorized();
    }
}
