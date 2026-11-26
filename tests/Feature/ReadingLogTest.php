<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReadingLogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_updating_progress_creates_reading_log_in_roadmap(): void
    {
        $book = Book::create([
            'title' => 'O Senhor dos Anéis',
            'author' => 'J.R.R. Tolkien',
            'pages' => 500,
            'current_page' => 0,
            'status' => 'want_to_read',
        ]);

        // First update: from page 0 to 45
        $res1 = $this->patchJson("/api/v1/books/{$book->id}/progress", [
            'current_page' => 45,
            'status' => 'reading',
        ]);

        $res1->assertStatus(200);
        $res1->assertJsonPath('data.current_page', 45);
        $res1->assertJsonCount(1, 'data.reading_logs');
        $res1->assertJsonPath('data.reading_logs.0.previous_page', 0);
        $res1->assertJsonPath('data.reading_logs.0.current_page', 45);
        $res1->assertJsonPath('data.reading_logs.0.pages_read', 45);

        // Second update: from page 45 to 120
        $res2 = $this->patchJson("/api/v1/books/{$book->id}/progress", [
            'current_page' => 120,
        ]);

        $res2->assertStatus(200);
        $res2->assertJsonPath('data.current_page', 120);
        $res2->assertJsonCount(2, 'data.reading_logs');
        $res2->assertJsonPath('data.reading_logs.1.previous_page', 45);
        $res2->assertJsonPath('data.reading_logs.1.current_page', 120);
        $res2->assertJsonPath('data.reading_logs.1.pages_read', 75);

        // Verify show endpoint also returns the roadmap
        $resShow = $this->getJson("/api/v1/books/{$book->id}");
        $resShow->assertStatus(200);
        $resShow->assertJsonCount(2, 'data.reading_logs');
    }

    public function test_user_cannot_update_or_see_reading_logs_of_another_user(): void
    {
        $otherUser = User::factory()->create();
        Sanctum::actingAs($otherUser);
        $otherBook = Book::create([
            'title' => 'Livro Privado',
            'author' => 'Outro Autor',
            'pages' => 300,
            'current_page' => 10,
        ]);

        Sanctum::actingAs($this->user);
        $res = $this->patchJson("/api/v1/books/{$otherBook->id}/progress", [
            'current_page' => 50,
        ]);

        $res->assertStatus(404);
        $this->assertDatabaseMissing('reading_logs', [
            'book_id' => $otherBook->id,
            'current_page' => 50,
        ]);
    }

    public function test_cannot_update_reading_progress_beyond_book_total_pages(): void
    {
        $book = Book::create([
            'title' => 'O Pequeno Príncipe',
            'author' => 'Antoine de Saint-Exupéry',
            'pages' => 100,
            'current_page' => 10,
            'status' => 'reading',
        ]);

        $res = $this->patchJson("/api/v1/books/{$book->id}/progress", [
            'current_page' => 150,
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors(['current_page']);
        $this->assertEquals(10, $book->fresh()->current_page);
    }

    public function test_can_update_reading_progress_up_to_total_pages(): void
    {
        $book = Book::create([
            'title' => 'O Pequeno Príncipe',
            'author' => 'Antoine de Saint-Exupéry',
            'pages' => 100,
            'current_page' => 10,
            'status' => 'reading',
        ]);

        $res = $this->patchJson("/api/v1/books/{$book->id}/progress", [
            'current_page' => 100,
        ]);

        $res->assertStatus(200);
        $this->assertEquals(100, $book->fresh()->current_page);
        $this->assertEquals('read', $book->fresh()->status);
    }
}
