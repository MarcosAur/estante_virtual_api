<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Movie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MigrateStorageImagesToS3Test extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_migrates_book_and_movie_images_from_local_to_s3_and_deletes_local_files(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $localCoverPath = "private/covers/{$this->user->id}/test_book.jpg";
        $localPosterPath = "private/posters/{$this->user->id}/test_movie.jpg";

        Storage::disk('local')->put($localCoverPath, 'fake-cover-content');
        Storage::disk('local')->put($localPosterPath, 'fake-poster-content');

        $book = Book::create([
            'user_id' => $this->user->id,
            'title' => 'Livro Teste',
            'author' => 'Autor Teste',
            'cover_path' => $localCoverPath,
            'status' => 'reading',
        ]);

        $movie = Movie::create([
            'user_id' => $this->user->id,
            'title' => 'Filme Teste',
            'poster_path' => $localPosterPath,
            'status' => 'want_to_watch',
        ]);

        $this->artisan('storage:migrate-to-s3', ['--force' => true])
            ->assertSuccessful();

        $book->refresh();
        $movie->refresh();

        $expectedCoverKey = "covers/{$this->user->id}/test_book.jpg";
        $expectedPosterKey = "posters/{$this->user->id}/test_movie.jpg";

        // Verifica envio para o S3
        Storage::disk('s3')->assertExists($expectedCoverKey);
        Storage::disk('s3')->assertExists($expectedPosterKey);

        // Verifica remoção do local
        Storage::disk('local')->assertMissing($localCoverPath);
        Storage::disk('local')->assertMissing($localPosterPath);

        // Verifica atualização no banco (URL S3)
        $this->assertEquals(Storage::disk('s3')->url($expectedCoverKey), $book->cover_path);
        $this->assertEquals(Storage::disk('s3')->url($expectedPosterKey), $movie->poster_path);
    }

    public function test_migrates_images_storing_as_relative_path(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $localCoverPath = "private/covers/{$this->user->id}/book_path.jpg";
        Storage::disk('local')->put($localCoverPath, 'content');

        $book = Book::create([
            'user_id' => $this->user->id,
            'title' => 'Livro Caminho Relativo',
            'author' => 'Autor',
            'cover_path' => $localCoverPath,
            'status' => 'reading',
        ]);

        $this->artisan('storage:migrate-to-s3', [
            '--as-path' => true,
            '--force' => true,
        ])->assertSuccessful();

        $book->refresh();
        $expectedKey = "covers/{$this->user->id}/book_path.jpg";

        Storage::disk('s3')->assertExists($expectedKey);
        $this->assertEquals($expectedKey, $book->cover_path);
    }

    public function test_dry_run_does_not_modify_storage_or_database(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $localCoverPath = "private/covers/{$this->user->id}/dry_run.jpg";
        Storage::disk('local')->put($localCoverPath, 'content');

        $book = Book::create([
            'user_id' => $this->user->id,
            'title' => 'Livro Dry Run',
            'author' => 'Autor',
            'cover_path' => $localCoverPath,
            'status' => 'reading',
        ]);

        $this->artisan('storage:migrate-to-s3', ['--dry-run' => true])
            ->assertSuccessful();

        $book->refresh();

        // Local permanece intacto
        Storage::disk('local')->assertExists($localCoverPath);
        // S3 não recebe
        Storage::disk('s3')->assertMissing("covers/{$this->user->id}/dry_run.jpg");
        // Banco inalterado
        $this->assertEquals($localCoverPath, $book->cover_path);
    }

    public function test_keep_local_flag_preserves_local_files(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $localCoverPath = "private/covers/{$this->user->id}/keep_local.jpg";
        Storage::disk('local')->put($localCoverPath, 'content');

        $book = Book::create([
            'user_id' => $this->user->id,
            'title' => 'Livro Keep Local',
            'author' => 'Autor',
            'cover_path' => $localCoverPath,
            'status' => 'reading',
        ]);

        $this->artisan('storage:migrate-to-s3', [
            '--keep-local' => true,
            '--force' => true,
        ])->assertSuccessful();

        $book->refresh();

        // Arquivo existe em ambos os discos
        Storage::disk('s3')->assertExists("covers/{$this->user->id}/keep_local.jpg");
        Storage::disk('local')->assertExists($localCoverPath);
    }

    public function test_handles_missing_local_file_gracefully(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $book = Book::create([
            'user_id' => $this->user->id,
            'title' => 'Livro Arquivo Ausente',
            'author' => 'Autor',
            'cover_path' => 'private/covers/nonexistent.jpg',
            'status' => 'reading',
        ]);

        $this->artisan('storage:migrate-to-s3', ['--force' => true])
            ->assertSuccessful();

        $book->refresh();
        $this->assertEquals('private/covers/nonexistent.jpg', $book->cover_path);
    }

    public function test_skips_already_remote_urls(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $remoteUrl = 'https://bucket.s3.amazonaws.com/covers/1/remote.jpg';

        $book = Book::create([
            'user_id' => $this->user->id,
            'title' => 'Livro Já Remoto',
            'author' => 'Autor',
            'cover_path' => $remoteUrl,
            'status' => 'reading',
        ]);

        $this->artisan('storage:migrate-to-s3', ['--force' => true])
            ->assertSuccessful();

        $book->refresh();
        $this->assertEquals($remoteUrl, $book->cover_path);
    }
}
