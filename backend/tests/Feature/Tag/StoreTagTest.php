<?php

namespace Tests\Feature\Tag;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_タグを作成して201とカード数0を返す(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/tags', ['name' => '設計']);

        $response->assertCreated()
            ->assertJsonPath('data.name', '設計')
            ->assertJsonPath('data.cards_count', 0);
        // 作ったタグの持ち主が、ログイン中のユーザー本人になっている
        $tag = Tag::findOrFail($response->json('data.id'));
        $this->assertSame($user->id, $tag->user_id);
        $this->assertSame('設計', $tag->name);
    }

    public function test_タグ名は50文字までなら作成でき51文字なら422を返す(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/tags', ['name' => str_repeat('あ', 50)])
            ->assertCreated();

        $this->actingAs($user)->postJson('/api/v1/tags', ['name' => str_repeat('い', 51)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_タグ名がないと422を返す(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/tags', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // 空白だけの名前も、前後の空白が取り除かれて空になるので 422 になる
        $this->actingAs($user)->postJson('/api/v1/tags', ['name' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_自分が持っている同じ名前のタグは422を返す(): void
    {
        $user = User::factory()->create();
        Tag::factory()->for($user)->create(['name' => '設計']);

        $response = $this->actingAs($user)->postJson('/api/v1/tags', ['name' => '設計']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_大文字小文字だけが違うタグ名も重複として422を返す(): void
    {
        $user = User::factory()->create();
        Tag::factory()->for($user)->create(['name' => 'Laravel']);

        $response = $this->actingAs($user)->postJson('/api/v1/tags', ['name' => 'laravel']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_他人が持っている同じ名前のタグは作成できる(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Tag::factory()->for($otherUser)->create(['name' => '設計']);

        $response = $this->actingAs($user)->postJson('/api/v1/tags', ['name' => '設計']);

        $response->assertCreated();
        $this->assertSame(1, $user->tags()->where('name', '設計')->count());
    }

    public function test_422のときはタグが作られない(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/tags', ['name' => str_repeat('あ', 51)])
            ->assertUnprocessable();

        $this->assertSame(0, Tag::count());
    }

    public function test_未ログインなら401を返す(): void
    {
        $response = $this->postJson('/api/v1/tags', ['name' => '設計']);

        $response->assertUnauthorized();
        $this->assertSame(0, Tag::count());
    }
}
