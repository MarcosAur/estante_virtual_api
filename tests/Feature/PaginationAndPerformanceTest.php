<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Movie;
use App\Models\MovieReview;
use App\Models\Review;
use App\Models\Tag;
use App\Models\User;
use App\Models\WritingEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaginationAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_books_index_defaults_to_ten_items_per_page(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            Book::create([
                'title' => "Book {$i}",
                'author' => "Author {$i}",
                'pages' => 200,
                'status' => 'reading',
                'synopsis' => "Heavy synopsis for book {$i}",
            ]);
        }

        $response = $this->getJson('/api/v1/books');

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 15)
            ->assertJsonPath('meta.last_page', 2);

        // Verify synopsis is omitted on index for performance
        $this->assertNull($response->json('data.0.synopsis'));

        // Verify custom per_page selection works (e.g. 20, 50, 100)
        $resCustom = $this->getJson('/api/v1/books?per_page=20');
        $resCustom->assertStatus(200)
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 20);
    }

    public function test_movies_index_defaults_to_ten_items_per_page(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            Movie::create([
                'title' => "Movie {$i}",
                'director' => "Director {$i}",
                'runtime_minutes' => 120,
                'status' => 'watching',
                'synopsis' => "Heavy synopsis for movie {$i}",
            ]);
        }

        $response = $this->getJson('/api/v1/movies');

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 12);

        $this->assertNull($response->json('data.0.synopsis'));
    }

    public function test_writing_entries_index_defaults_to_ten_items(): void
    {
        for ($i = 1; $i <= 14; $i++) {
            WritingEntry::create([
                'kind' => 'reflection',
                'title' => "Writing {$i}",
                'body' => "Body text {$i}",
                'entry_date' => now()->toDateString(),
            ]);
        }

        $response = $this->getJson('/api/v1/writings');

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 14);
    }

    public function test_reviews_and_movie_reviews_default_to_ten_items(): void
    {
        $book = Book::create(['title' => 'Sample Book', 'author' => 'Author', 'pages' => 100]);
        Review::create(['book_id' => $book->id, 'rating' => 5, 'body' => 'Great book']);

        $movie = Movie::create(['title' => 'Sample Movie', 'director' => 'Director', 'runtime_minutes' => 90]);
        MovieReview::create(['movie_id' => $movie->id, 'rating' => 5, 'body' => 'Great movie']);

        $resBooks = $this->getJson('/api/v1/reviews');
        $resBooks->assertStatus(200)->assertJsonPath('meta.per_page', 10);

        $resMovies = $this->getJson('/api/v1/movie-reviews');
        $resMovies->assertStatus(200)->assertJsonPath('meta.per_page', 10);
    }

    public function test_tags_remain_unpaginated_for_forms_and_filters(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            Tag::create(['name' => "Tag {$i}"]);
        }

        $response = $this->getJson('/api/v1/tags');

        $response->assertStatus(200)
            ->assertJsonCount(15, 'data');
        $this->assertNull($response->json('meta'));
    }
}
