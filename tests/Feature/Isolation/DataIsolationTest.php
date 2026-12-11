<?php

namespace Tests\Feature\Isolation;

use App\Models\Book;
use App\Models\Movie;
use App\Models\MovieReview;
use App\Models\Review;
use App\Models\Season;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DataIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;
    private User $userB;
    private Book $bookA;
    private Movie $movieA;
    private Series $seriesA;
    private Season $seasonA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::factory()->create([
            'name' => 'User A',
            'email' => 'user_a@example.com',
        ]);

        $this->userB = User::factory()->create([
            'name' => 'User B',
            'email' => 'user_b@example.com',
        ]);

        // Create resource as User A
        Sanctum::actingAs($this->userA);
        $this->bookA = Book::create([
            'title' => 'Livro Secreto do Usuario A',
            'author' => 'Autor Secreto',
            'status' => 'reading',
            'pages' => 350,
            'current_page' => 120,
        ]);

        $this->movieA = Movie::create([
            'title' => 'Filme Secreto do Usuario A',
            'director' => 'Diretor Secreto',
            'status' => 'watched',
            'year' => 2023,
            'watched_at' => now()->toDateString(),
        ]);

        $this->seriesA = Series::create([
            'title' => 'Serie Secreta do Usuario A',
            'director' => 'Diretor Serie A',
            'status' => 'watching',
        ]);

        $this->seasonA = $this->seriesA->seasons()->create([
            'season_number' => 1,
            'episodes_count' => 10,
            'release_year' => 2024,
            'current_episode' => 2,
            'status' => 'watching',
        ]);
    }

    public function test_user_b_cannot_view_user_a_book_and_gets_404(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->getJson("/api/v1/books/{$this->bookA->id}");

        $response->assertStatus(404);
    }

    public function test_user_b_does_not_see_user_a_book_in_listings_or_search(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->getJson('/api/v1/books');
        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');

        $searchResponse = $this->getJson('/api/v1/books?q=Secreto');
        $searchResponse->assertStatus(200);
        $searchResponse->assertJsonCount(0, 'data');
    }

    public function test_user_b_cannot_update_user_a_book(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->putJson("/api/v1/books/{$this->bookA->id}", [
            'title' => 'Tentativa de Hack',
        ]);

        $response->assertStatus(404);
        $this->assertDatabaseHas('books', [
            'id' => $this->bookA->id,
            'title' => 'Livro Secreto do Usuario A',
        ]);
    }

    public function test_user_b_cannot_delete_user_a_book(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->deleteJson("/api/v1/books/{$this->bookA->id}");

        $response->assertStatus(404);
        $this->assertDatabaseHas('books', [
            'id' => $this->bookA->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_b_cannot_update_progress_of_user_a_book(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->patchJson("/api/v1/books/{$this->bookA->id}/progress", [
            'current_page' => 200,
        ]);

        $response->assertStatus(404);
    }

    public function test_user_b_cannot_access_user_a_cover(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        Sanctum::actingAs($this->userA);
        $file = UploadedFile::fake()->image('capa.jpg');
        $this->postJson("/api/v1/books/{$this->bookA->id}/cover", ['cover' => $file])
            ->assertStatus(200);

        Sanctum::actingAs($this->userB);
        $response = $this->getJson("/api/v1/books/{$this->bookA->id}/cover");
        $response->assertStatus(404);
    }

    public function test_user_b_cannot_see_user_a_reviews(): void
    {
        Sanctum::actingAs($this->userA);
        $this->postJson("/api/v1/books/{$this->bookA->id}/review", [
            'rating' => 4.5,
            'title' => 'Review confidencial',
            'body' => 'Muito bom!',
        ])->assertSuccessful();

        Sanctum::actingAs($this->userB);

        $this->getJson("/api/v1/books/{$this->bookA->id}/review")->assertStatus(404);

        $response = $this->getJson('/api/v1/reviews');
        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');
    }

    public function test_user_b_cannot_see_or_delete_user_a_tags(): void
    {
        Sanctum::actingAs($this->userA);
        $tag = Tag::create(['name' => 'Ficção Científica']);

        Sanctum::actingAs($this->userB);
        $response = $this->getJson('/api/v1/tags');
        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');

        $this->deleteJson("/api/v1/tags/{$tag->id}")->assertStatus(404);
    }

    public function test_user_cannot_force_user_id_in_creation(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->postJson('/api/v1/books', [
            'title' => 'Livro Criado pelo User B',
            'author' => 'Autor B',
            'status' => 'want_to_read',
            'user_id' => $this->userA->id,
        ]);

        $response->assertStatus(201);
        $bookId = $response->json('data.id');

        $this->assertDatabaseHas('books', [
            'id' => $bookId,
            'user_id' => $this->userB->id,
        ]);
        $this->assertDatabaseMissing('books', [
            'id' => $bookId,
            'user_id' => $this->userA->id,
        ]);
    }

    public function test_user_cannot_attach_other_users_tags(): void
    {
        Sanctum::actingAs($this->userA);
        $tagA = Tag::create(['name' => 'Tag Privada A']);

        Sanctum::actingAs($this->userB);
        $response = $this->postJson('/api/v1/books', [
            'title' => 'Livro do User B',
            'author' => 'Autor B',
            'status' => 'want_to_read',
            'tag_ids' => [$tagA->id],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['tag_ids.0']);
    }

    public function test_user_b_stats_do_not_include_user_a_data(): void
    {
        Sanctum::actingAs($this->userA);
        Book::create([
            'title' => 'Livro Lido A',
            'author' => 'Autor A',
            'status' => 'read',
            'pages' => 320,
            'finished_at' => now()->toDateString(),
        ]);

        Sanctum::actingAs($this->userB);
        $response = $this->getJson('/api/v1/stats');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'total_books' => 0,
                'read_this_year' => 0,
                'pages_read_this_year' => 0,
            ],
        ]);
        $response->assertJsonMissing(['reading_goal']);
    }

    public function test_user_b_cannot_view_user_a_movie_and_gets_404(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->getJson("/api/v1/movies/{$this->movieA->id}");

        $response->assertStatus(404);
    }

    public function test_user_b_does_not_see_user_a_movie_in_listings_or_search(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->getJson('/api/v1/movies');
        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');

        $searchResponse = $this->getJson('/api/v1/movies?q=Secreto');
        $searchResponse->assertStatus(200);
        $searchResponse->assertJsonCount(0, 'data');
    }

    public function test_user_b_cannot_update_user_a_movie(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->putJson("/api/v1/movies/{$this->movieA->id}", [
            'title' => 'Tentativa de Hack Filme',
        ]);

        $response->assertStatus(404);
        $this->assertDatabaseHas('movies', [
            'id' => $this->movieA->id,
            'title' => 'Filme Secreto do Usuario A',
        ]);
    }

    public function test_user_b_cannot_delete_user_a_movie(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->deleteJson("/api/v1/movies/{$this->movieA->id}");

        $response->assertStatus(404);
        $this->assertDatabaseHas('movies', [
            'id' => $this->movieA->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_b_cannot_access_user_a_movie_poster(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        Sanctum::actingAs($this->userA);
        $file = UploadedFile::fake()->image('poster.jpg');
        $this->postJson("/api/v1/movies/{$this->movieA->id}/poster", ['poster' => $file])
            ->assertStatus(200);

        Sanctum::actingAs($this->userB);
        $response = $this->getJson("/api/v1/movies/{$this->movieA->id}/poster");
        $response->assertStatus(404);
    }

    public function test_user_b_cannot_see_user_a_movie_reviews(): void
    {
        Sanctum::actingAs($this->userA);
        $this->postJson("/api/v1/movies/{$this->movieA->id}/review", [
            'rating' => 5.0,
            'title' => 'Review confidencial de filme',
            'body' => 'Excelente!',
        ])->assertSuccessful();

        Sanctum::actingAs($this->userB);

        $this->getJson("/api/v1/movies/{$this->movieA->id}/review")->assertStatus(404);

        $response = $this->getJson('/api/v1/movie-reviews');
        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');
    }

    public function test_user_cannot_force_user_id_in_movie_creation(): void
    {
        Sanctum::actingAs($this->userB);

        $response = $this->postJson('/api/v1/movies', [
            'title' => 'Filme Criado pelo User B',
            'director' => 'Diretor B',
            'status' => 'want_to_watch',
            'user_id' => $this->userA->id,
        ]);

        $response->assertStatus(201);
        $movieId = $response->json('data.id');

        $this->assertDatabaseHas('movies', [
            'id' => $movieId,
            'user_id' => $this->userB->id,
        ]);
        $this->assertDatabaseMissing('movies', [
            'id' => $movieId,
            'user_id' => $this->userA->id,
        ]);
    }

    public function test_user_cannot_attach_other_users_tags_to_movie(): void
    {
        Sanctum::actingAs($this->userA);
        $tagA = Tag::create(['name' => 'Tag Privada Filme A']);

        Sanctum::actingAs($this->userB);
        $response = $this->postJson('/api/v1/movies', [
            'title' => 'Filme do User B',
            'director' => 'Diretor B',
            'status' => 'want_to_watch',
            'tag_ids' => [$tagA->id],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['tag_ids.0']);
    }

    public function test_user_b_stats_do_not_include_user_a_movie_data(): void
    {
        Sanctum::actingAs($this->userA);
        MovieReview::create([
            'movie_id' => $this->movieA->id,
            'rating' => 4.5,
            'title' => 'Boa nota',
            'body' => 'Muito bom.',
        ]);

        Sanctum::actingAs($this->userB);
        $response = $this->getJson('/api/v1/stats');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'total_movies' => 0,
                'movies_watched_this_year' => 0,
                'movies_average_rating' => 0,
                'movies_reviews_count' => 0,
            ],
        ]);
    }

    public function test_user_b_cannot_access_or_modify_user_a_series_seasons_progress_or_reviews(): void
    {
        Sanctum::actingAs($this->userA);
        $this->postJson("/api/v1/series/{$this->seriesA->id}/review", [
            'rating' => 4.5,
            'body' => 'Resenha privada da série.',
        ])->assertSuccessful();

        $this->postJson("/api/v1/series/{$this->seriesA->id}/seasons/{$this->seasonA->id}/review", [
            'rating' => 5.0,
            'body' => 'Resenha privada da temporada.',
        ])->assertSuccessful();

        Sanctum::actingAs($this->userB);

        // Series endpoints
        $this->getJson('/api/v1/series')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/series/{$this->seriesA->id}")->assertStatus(404);
        $this->putJson("/api/v1/series/{$this->seriesA->id}", ['title' => 'Hack'])->assertStatus(404);
        $this->deleteJson("/api/v1/series/{$this->seriesA->id}")->assertStatus(404);

        // Season & episode progress endpoints
        $this->postJson("/api/v1/series/{$this->seriesA->id}/seasons", [
            'season_number' => 2,
            'episodes_count' => 8,
        ])->assertStatus(404);
        $this->patchJson("/api/v1/series/{$this->seriesA->id}/seasons/{$this->seasonA->id}/progress", [
            'current_episode' => 5,
        ])->assertStatus(404);

        // Series & Season review endpoints
        $this->getJson("/api/v1/series/{$this->seriesA->id}/review")->assertStatus(404);
        $this->getJson("/api/v1/series/{$this->seriesA->id}/seasons/{$this->seasonA->id}/review")->assertStatus(404);
        $this->getJson('/api/v1/series-reviews')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/season-reviews')->assertStatus(200)->assertJsonCount(0, 'data');

        // Stats isolation
        $this->getJson('/api/v1/stats')->assertStatus(200)->assertJson([
            'data' => [
                'total_series' => 0,
                'series_watched_this_year' => 0,
                'episodes_watched_this_year' => 0,
                'series_reviews_count' => 0,
            ],
        ]);
    }
}
