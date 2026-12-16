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

class StoreCardTest extends TestCase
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
            'term' => 'with()',
            'plain_summary' => '関連する情報を、まとめて先に読み込んでおく',
            'usage_context' => 'カード一覧で各カードのタグも表示するとき',
            'category' => 'laravel',
        ];
    }

    // ---------------------------------------------------------------
    // 正常系
    // ---------------------------------------------------------------

    public function test_全項目を送るとカードとタグを作成して201を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/cards', [
            'term' => 'with()',
            'plain_summary' => '関連する情報を、まとめて先に読み込んでおく',
            'usage_context' => 'カード一覧で各カードのタグも表示するとき',
            'pitfall' => 'with() を付けないと N+1 問題が起きる',
            'category' => 'laravel',
            'code_example' => '$cards = Card::with(\'tags\')->get();',
            'code_explanation' => '1行目: カードとタグをまとめて取得する',
            'tags' => ['Eloquent', '性能'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.term', 'with()')
            ->assertJsonPath('data.plain_summary', '関連する情報を、まとめて先に読み込んでおく')
            ->assertJsonPath('data.usage_context', 'カード一覧で各カードのタグも表示するとき')
            ->assertJsonPath('data.pitfall', 'with() を付けないと N+1 問題が起きる')
            ->assertJsonPath('data.category', 'laravel')
            ->assertJsonPath('data.code_example', '$cards = Card::with(\'tags\')->get();')
            ->assertJsonPath('data.code_explanation', '1行目: カードとタグをまとめて取得する')
            ->assertJsonCount(2, 'data.tags');

        // 作成したカードの持ち主が、ログイン中のユーザー本人になっている
        $card = Card::findOrFail($response->json('data.id'));
        $this->assertSame($user->id, $card->user_id);
        $this->assertEqualsCanonicalizing(['Eloquent', '性能'], $card->tags->pluck('name')->all());
    }

    public function test_新規作成したカードはステージ0で次回復習日は1日後になる(): void
    {
        // DB は秒単位で保存するので、時刻も秒単位で止めて比べる
        $this->freezeSecond();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $this->requiredPayload());

        $response->assertCreated()
            ->assertJsonPath('data.review_stage', 0)
            ->assertJsonPath('data.next_review_at', now()->addDay()->toIso8601String())
            ->assertJsonPath('data.last_reviewed_at', null);
    }

    public function test_必須項目だけでも作成できる(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $this->requiredPayload());

        $response->assertCreated()
            ->assertJsonPath('data.pitfall', null)
            ->assertJsonPath('data.code_example', null)
            ->assertJsonPath('data.code_explanation', null);
    }

    public function test_tags_を省略するとタグなしで作成できる(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $this->requiredPayload());

        $response->assertCreated()
            ->assertJsonPath('data.tags', []);
    }

    public function test_tags_が_null_ならタグなしで作成できる(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();
        $payload['tags'] = null;

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tags', []);
    }

    public function test_tags_が空配列ならタグなしで作成できる(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();
        $payload['tags'] = [];

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tags', []);
    }

    public function test_同じ名前の既存タグは使い回し新しい名前のタグだけ作られる(): void
    {
        $user = User::factory()->create();
        $existingTag = Tag::factory()->for($user)->create(['name' => '設計']);
        $payload = $this->requiredPayload();
        $payload['tags'] = ['設計', '新しいタグ'];

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $payload);

        $response->assertCreated();
        // 「設計」は作り直されず、「新しいタグ」の1件だけが増える
        $this->assertSame(2, $user->tags()->count());
        $tagIds = collect($response->json('data.tags'))->pluck('id')->all();
        $this->assertContains($existingTag->id, $tagIds);
    }

    public function test_他人が持っている同じ名前のタグは使わず自分用に作られる(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherUsersTag = Tag::factory()->for($otherUser)->create(['name' => '設計']);
        $payload = $this->requiredPayload();
        $payload['tags'] = ['設計'];

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $payload);

        $response->assertCreated();
        $this->assertNotSame($otherUsersTag->id, $response->json('data.tags.0.id'));
        $this->assertSame(1, $user->tags()->where('name', '設計')->count());
    }

    public function test_user_id_や_review_stage_を送っても無視される(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $payload = $this->requiredPayload();
        $payload['user_id'] = $otherUser->id;
        $payload['review_stage'] = 5;
        $payload['next_review_at'] = '2099-01-01T00:00:00+00:00';

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.review_stage', 0);
        $card = Card::findOrFail($response->json('data.id'));
        $this->assertSame($user->id, $card->user_id);
        $this->assertNotSame(2099, $card->next_review_at->year);
    }

    // ---------------------------------------------------------------
    // 異常系（422）
    // ---------------------------------------------------------------

    public function test_必須項目がないと422を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/cards', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['term', 'plain_summary', 'usage_context', 'category']);
    }

    public function test_決められたカテゴリ以外は422を返す(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();
        $payload['category'] = 'java';

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $payload);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);
    }

    public function test_用語は120文字までなら作成でき121文字なら422を返す(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();

        $payload['term'] = str_repeat('あ', 120);
        $this->actingAs($user)->postJson('/api/v1/cards', $payload)
            ->assertCreated();

        $payload['term'] = str_repeat('あ', 121);
        $this->actingAs($user)->postJson('/api/v1/cards', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['term']);
    }

    public function test_タグは10個までなら作成でき11個なら422を返す(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();

        // range(1, 10) → [1, 2, ..., 10] を「タグ1」〜「タグ10」に変える
        $payload['tags'] = array_map(fn (int $number) => 'タグ'.$number, range(1, 10));
        $this->actingAs($user)->postJson('/api/v1/cards', $payload)
            ->assertCreated()
            ->assertJsonCount(10, 'data.tags');

        $payload['tags'] = array_map(fn (int $number) => 'タグ'.$number, range(1, 11));
        $this->actingAs($user)->postJson('/api/v1/cards', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags']);
    }

    public function test_タグ名は50文字までなら作成でき51文字なら422を返す(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();

        $payload['tags'] = [str_repeat('あ', 50)];
        $this->actingAs($user)->postJson('/api/v1/cards', $payload)
            ->assertCreated();

        $payload['tags'] = [str_repeat('い', 51)];
        $this->actingAs($user)->postJson('/api/v1/cards', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags.0']);
    }

    public function test_大文字小文字だけが違うタグ名を同時に送ると422を返す(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();
        $payload['tags'] = ['Laravel', 'laravel'];

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $payload);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['tags.0', 'tags.1']);
    }

    public function test_422のときはカードもタグも作られない(): void
    {
        $user = User::factory()->create();
        $payload = $this->requiredPayload();
        $payload['category'] = 'java';
        $payload['tags'] = ['設計'];

        $this->actingAs($user)->postJson('/api/v1/cards', $payload)
            ->assertUnprocessable();

        $this->assertSame(0, Card::count());
        $this->assertSame(0, Tag::count());
    }

    // ---------------------------------------------------------------
    // その他
    // ---------------------------------------------------------------

    public function test_タグ付けの途中で失敗するとカードも保存されない(): void
    {
        // タグ付けを担当する SyncCardTagsAction を偽物に差し替え、わざと失敗させる
        $this->mock(SyncCardTagsAction::class, function (MockInterface $mock) {
            $mock->shouldReceive('execute')->andThrow(new RuntimeException('タグ付けに失敗しました'));
        });
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/cards', $this->requiredPayload());

        $response->assertServerError();
        // トランザクションが取り消されるので、先に保存したカードも残らない
        $this->assertSame(0, Card::count());
    }

    public function test_未ログインなら401を返す(): void
    {
        $response = $this->postJson('/api/v1/cards', $this->requiredPayload());

        $response->assertUnauthorized();
        $this->assertSame(0, Card::count());
    }
}
