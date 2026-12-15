<?php

namespace Tests\Feature\Card;

use App\Models\Card;
use App\Models\ReviewLog;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteCardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 指定したカードに復習履歴を1件付ける
     */
    private function addReviewLog(User $user, Card $card): ReviewLog
    {
        $reviewLog = new ReviewLog([
            'question_mode' => 'term_to_explain',
            'user_answer' => 'テスト用の回答',
            'ai_rating' => 'perfect',
            'ai_feedback' => 'テスト用のフィードバック',
            'stage_before' => 0,
            'stage_after' => 1,
            'reviewed_at' => now(),
        ]);
        // user_id と card_id は一括代入の対象外なので、1つずつ入れる
        $reviewLog->user_id = $user->id;
        $reviewLog->card_id = $card->id;
        $reviewLog->save();

        return $reviewLog;
    }

    public function test_自分のカードを削除すると204を返しデータベースから消える(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();

        $response = $this->actingAs($user)->deleteJson("/api/v1/cards/{$card->id}");

        $response->assertNoContent();
        $this->assertModelMissing($card);
    }

    public function test_カードを削除してもタグは残り紐付けだけが外れる(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();
        $tag = Tag::factory()->for($user)->create();
        $card->tags()->attach($tag->id);

        $this->actingAs($user)->deleteJson("/api/v1/cards/{$card->id}")->assertNoContent();

        $this->assertModelExists($tag);
        $this->assertDatabaseMissing('card_tag', [
            'card_id' => $card->id,
            'tag_id' => $tag->id,
        ]);
    }

    public function test_カードを削除するとそのカードの復習履歴も消える(): void
    {
        $user = User::factory()->create();
        $card = Card::factory()->for($user)->create();
        $reviewLog = $this->addReviewLog($user, $card);

        $this->actingAs($user)->deleteJson("/api/v1/cards/{$card->id}")->assertNoContent();

        $this->assertModelMissing($reviewLog);
    }

    public function test_他人のカードは403を返し削除されない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $card = Card::factory()->for($owner)->create();

        $response = $this->actingAs($otherUser)->deleteJson("/api/v1/cards/{$card->id}");

        $response->assertForbidden();
        $this->assertModelExists($card);
    }

    public function test_存在しないカードは404を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->deleteJson('/api/v1/cards/999999');

        $response->assertNotFound();
    }

    public function test_未ログインなら401を返し削除されない(): void
    {
        $card = Card::factory()->create();

        $response = $this->deleteJson("/api/v1/cards/{$card->id}");

        $response->assertUnauthorized();
        $this->assertModelExists($card);
    }
}
