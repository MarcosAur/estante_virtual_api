<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Movie;
use App\Models\Series;
use App\Models\User;
use App\Models\WritingEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Compartilhamento de posts: privado só o dono vê, público aparece na Comunidade para todos.
 */
class CommunityFeedTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;
    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);
        $this->bruno = User::factory()->create(['name' => 'Bruno', 'email' => 'bruno@example.com']);
    }

    private function writing(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'reflection',
            'title' => 'Um pensamento',
            'body' => 'Texto do pensamento.',
            'entry_date' => now()->toDateString(),
        ], $overrides);
    }

    public function test_new_writing_is_private_by_default(): void
    {
        Sanctum::actingAs($this->ana);

        $this->postJson('/api/v1/writings', $this->writing())
            ->assertStatus(201)
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.published_at', null);

        Sanctum::actingAs($this->bruno);
        $this->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_public_writing_appears_for_other_users_without_email(): void
    {
        Sanctum::actingAs($this->ana);
        $this->postJson('/api/v1/writings', $this->writing(['title' => 'Público', 'is_public' => true]))
            ->assertStatus(201)
            ->assertJsonPath('data.is_public', true);
        $this->postJson('/api/v1/writings', $this->writing(['title' => 'Secreto']))->assertStatus(201);

        Sanctum::actingAs($this->bruno);
        $response = $this->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'writing')
            ->assertJsonPath('data.0.title', 'Público')
            ->assertJsonPath('data.0.author.name', 'Ana')
            ->assertJsonPath('data.0.is_mine', false)
            ->assertJsonPath('data.0.writing.kind', 'reflection');

        $this->assertStringNotContainsString('ana@example.com', $response->getContent());
        $this->assertStringNotContainsString('Secreto', $response->getContent());
    }

    public function test_other_users_still_cannot_open_or_edit_a_public_post(): void
    {
        Sanctum::actingAs($this->ana);
        $id = $this->postJson('/api/v1/writings', $this->writing(['is_public' => true]))->json('data.id');

        Sanctum::actingAs($this->bruno);
        $this->getJson("/api/v1/writings/{$id}")->assertNotFound();
        $this->putJson("/api/v1/writings/{$id}", ['title' => 'Hackeado'])->assertNotFound();
        $this->deleteJson("/api/v1/writings/{$id}")->assertNotFound();

        $this->assertDatabaseHas('writing_entries', ['id' => $id, 'title' => 'Um pensamento', 'deleted_at' => null]);
    }

    public function test_making_a_post_private_again_removes_it_from_the_feed(): void
    {
        Sanctum::actingAs($this->ana);
        $id = $this->postJson('/api/v1/writings', $this->writing(['is_public' => true]))->json('data.id');

        $this->putJson("/api/v1/writings/{$id}", ['is_public' => false])
            ->assertOk()
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.published_at', null);

        Sanctum::actingAs($this->bruno);
        $this->getJson('/api/v1/feed')->assertJsonCount(0, 'data');
    }

    public function test_updating_other_fields_keeps_the_visibility(): void
    {
        Sanctum::actingAs($this->ana);
        $id = $this->postJson('/api/v1/writings', $this->writing(['is_public' => true]))->json('data.id');

        $this->putJson("/api/v1/writings/{$id}", ['title' => 'Novo título'])
            ->assertOk()
            ->assertJsonPath('data.is_public', true);
    }

    public function test_public_reviews_of_every_kind_show_the_reviewed_item(): void
    {
        Sanctum::actingAs($this->ana);

        $book = Book::create(['title' => 'Dom Casmurro', 'author' => 'Machado de Assis']);
        $movie = Movie::create(['title' => 'Cidade de Deus', 'director' => 'Fernando Meirelles', 'year' => 2002]);
        $series = Series::create(['title' => 'Dark', 'director' => 'Baran bo Odar', 'status' => 'watching']);
        $season = $series->seasons()->create(['season_number' => 2, 'episodes_count' => 8]);

        $this->postJson("/api/v1/books/{$book->id}/review", ['rating' => 5, 'body' => 'Capitu traiu?', 'is_public' => true])
            ->assertSuccessful()->assertJsonPath('data.is_public', true);
        $this->postJson("/api/v1/movies/{$movie->id}/review", ['rating' => 4.5, 'is_public' => true])->assertSuccessful();
        $this->postJson("/api/v1/series/{$series->id}/review", ['rating' => 4, 'body' => 'Confusa e ótima.', 'has_spoiler' => true, 'is_public' => true])->assertSuccessful();
        $this->postJson("/api/v1/series/{$series->id}/seasons/{$season->id}/review", ['rating' => 3.5, 'is_public' => true])->assertSuccessful();

        Sanctum::actingAs($this->bruno);
        $data = collect($this->getJson('/api/v1/feed?type=reviews')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->json('data'))->keyBy('type');

        $this->assertSame('Dom Casmurro', $data['book_review']['subject']['title']);
        $this->assertSame('Machado de Assis', $data['book_review']['subject']['subtitle']);
        $this->assertSame('Fernando Meirelles · 2002', $data['movie_review']['subject']['subtitle']);
        $this->assertTrue($data['series_review']['has_spoiler']);
        $this->assertSame('Dark', $data['season_review']['subject']['title']);
        $this->assertSame('Temporada 2', $data['season_review']['subject']['subtitle']);
        $this->assertEquals(3.5, $data['season_review']['rating']);

        // O filtro de escritas não traz resenhas
        $this->getJson('/api/v1/feed?type=writings')->assertJsonCount(0, 'data');
    }

    public function test_review_update_without_is_public_keeps_it_public(): void
    {
        Sanctum::actingAs($this->ana);
        $book = Book::create(['title' => 'Vidas Secas', 'author' => 'Graciliano Ramos']);

        $this->postJson("/api/v1/books/{$book->id}/review", ['rating' => 4, 'body' => 'Seco.', 'is_public' => true]);
        $this->putJson("/api/v1/books/{$book->id}/review", ['rating' => 5, 'body' => 'Revisitado.'])
            ->assertOk()
            ->assertJsonPath('data.is_public', true);
    }

    public function test_review_of_a_deleted_book_leaves_the_feed(): void
    {
        Sanctum::actingAs($this->ana);
        $book = Book::create(['title' => 'Livro apagado', 'author' => 'Alguém']);
        $this->postJson("/api/v1/books/{$book->id}/review", ['rating' => 4, 'body' => 'Ok.', 'is_public' => true]);
        $book->delete();

        Sanctum::actingAs($this->bruno);
        $this->getJson('/api/v1/feed')->assertJsonCount(0, 'data');
    }

    public function test_own_public_posts_are_flagged_as_mine(): void
    {
        Sanctum::actingAs($this->ana);
        $this->postJson('/api/v1/writings', $this->writing(['is_public' => true]));

        $this->getJson('/api/v1/feed')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_mine', true);
    }

    public function test_feed_is_ordered_by_publication_and_paginated(): void
    {
        Sanctum::actingAs($this->ana);
        foreach (range(1, 5) as $i) {
            $this->travel(1)->minutes();
            $this->postJson('/api/v1/writings', $this->writing(['title' => "Post {$i}", 'is_public' => true]));
        }

        Sanctum::actingAs($this->bruno);
        $this->getJson('/api/v1/feed?per_page=2&page=1')
            ->assertJsonPath('data.0.title', 'Post 5')
            ->assertJsonPath('data.1.title', 'Post 4')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/v1/feed?per_page=2&page=3')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Post 1');
    }

    public function test_feed_requires_login(): void
    {
        $this->getJson('/api/v1/feed')->assertUnauthorized();
    }

    public function test_writings_list_is_still_isolated_per_user(): void
    {
        Sanctum::actingAs($this->ana);
        $this->postJson('/api/v1/writings', $this->writing(['is_public' => true]));

        Sanctum::actingAs($this->bruno);
        $this->getJson('/api/v1/writings')->assertOk()->assertJsonCount(0, 'data');
    }
}
