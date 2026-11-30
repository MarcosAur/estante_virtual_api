<?php

namespace Tests\Feature;

use App\Contracts\TemporaryUrlGeneratorInterface;
use App\Models\Book;
use App\Models\Movie;
use App\Models\MovieReview;
use App\Models\Review;
use App\Models\User;
use App\Services\MediaUrlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class S3TemporaryMediaUrlTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_book_and_movie_resources_return_s3_temporary_urls_when_default_disk_is_s3(): void
    {
        $fakeS3 = Storage::fake('s3');
        $fakeS3->buildTemporaryUrlsUsing(function (string $path, $expiration): string {
            return "https://estante-bucket.s3.us-east-1.amazonaws.com/{$path}?X-Amz-Signature=signed&Expires={$expiration->getTimestamp()}";
        });

        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.bucket' => 'estante-bucket',
            'filesystems.disks.s3.region' => 'us-east-1',
        ]);

        $book = Book::create([
            'title' => 'Duna',
            'author' => 'Frank Herbert',
            'cover_path' => "covers/{$this->user->id}/duna.jpg",
            'status' => 'read',
        ]);

        $movie = Movie::create([
            'title' => 'Duna: Parte Dois',
            'director' => 'Denis Villeneuve',
            'poster_path' => "posters/{$this->user->id}/duna2.jpg",
            'status' => 'watched',
        ]);

        $bookResponse = $this->getJson("/api/v1/books/{$book->id}");
        $bookResponse->assertStatus(200);
        $this->assertStringContainsString("covers/{$this->user->id}/duna.jpg?X-Amz-Signature=signed", $bookResponse->json('data.cover_url'));

        $movieResponse = $this->getJson("/api/v1/movies/{$movie->id}");
        $movieResponse->assertStatus(200);
        $this->assertStringContainsString("posters/{$this->user->id}/duna2.jpg?X-Amz-Signature=signed", $movieResponse->json('data.poster_url'));
    }

    public function test_stored_s3_urls_are_converted_to_fresh_temporary_urls(): void
    {
        $fakeS3 = Storage::fake('s3');
        $fakeS3->buildTemporaryUrlsUsing(function (string $path): string {
            return "https://estante-bucket.s3.us-east-1.amazonaws.com/{$path}?X-Amz-Signature=fresh";
        });

        config([
            'filesystems.default' => 'local',
            'filesystems.disks.s3.bucket' => 'estante-bucket',
            'filesystems.disks.s3.region' => 'us-east-1',
        ]);

        $book = Book::create([
            'title' => 'Fundação',
            'author' => 'Isaac Asimov',
            'cover_path' => "https://estante-bucket.s3.us-east-1.amazonaws.com/covers/{$this->user->id}/fundacao.jpg",
            'status' => 'reading',
        ]);

        Review::create([
            'book_id' => $book->id,
            'rating' => 5.0,
            'title' => 'Clássico',
            'body' => 'Excelente.',
        ]);

        $movie = Movie::create([
            'title' => 'Interestelar',
            'director' => 'Christopher Nolan',
            'poster_path' => "https://estante-bucket.s3.us-east-1.amazonaws.com/posters/{$this->user->id}/interestelar.jpg",
            'status' => 'watched',
        ]);

        MovieReview::create([
            'movie_id' => $movie->id,
            'rating' => 5.0,
            'title' => 'Incrível',
            'body' => 'Obra-prima.',
        ]);

        $this->getJson('/api/v1/books')
            ->assertStatus(200)
            ->assertJsonPath(
                'data.0.cover_url',
                "https://estante-bucket.s3.us-east-1.amazonaws.com/covers/{$this->user->id}/fundacao.jpg?X-Amz-Signature=fresh"
            );

        $this->getJson('/api/v1/reviews')
            ->assertStatus(200)
            ->assertJsonPath(
                'data.0.book.cover_url',
                "https://estante-bucket.s3.us-east-1.amazonaws.com/covers/{$this->user->id}/fundacao.jpg?X-Amz-Signature=fresh"
            );

        $this->getJson('/api/v1/movie-reviews')
            ->assertStatus(200)
            ->assertJsonPath(
                'data.0.movie.poster_url',
                "https://estante-bucket.s3.us-east-1.amazonaws.com/posters/{$this->user->id}/interestelar.jpg?X-Amz-Signature=fresh"
            );
    }

    public function test_cover_and_poster_endpoints_redirect_to_temporary_s3_url(): void
    {
        Storage::fake('local');
        $fakeS3 = Storage::fake('s3');
        $fakeS3->buildTemporaryUrlsUsing(function (string $path): string {
            return "https://estante-bucket.s3.us-east-1.amazonaws.com/{$path}?X-Amz-Signature=redirect";
        });

        config([
            'filesystems.disks.s3.bucket' => 'estante-bucket',
            'filesystems.disks.s3.region' => 'us-east-1',
        ]);

        $coverKey = "covers/{$this->user->id}/capa_s3.jpg";
        $posterKey = "posters/{$this->user->id}/poster_s3.jpg";
        Storage::disk('s3')->put($coverKey, 'fake-image');
        Storage::disk('s3')->put($posterKey, 'fake-poster');

        $book = Book::create([
            'title' => 'O Hobbit',
            'author' => 'J.R.R. Tolkien',
            'cover_path' => $coverKey,
            'status' => 'read',
        ]);

        $movie = Movie::create([
            'title' => 'O Senhor dos Anéis',
            'director' => 'Peter Jackson',
            'poster_path' => $posterKey,
            'status' => 'watched',
        ]);

        // Listagem com FILESYSTEM_DISK=local mas imagem migrada para S3 retorna URL temporária diretamente
        $this->getJson("/api/v1/books/{$book->id}")
            ->assertStatus(200)
            ->assertJsonPath(
                'data.cover_url',
                "https://estante-bucket.s3.us-east-1.amazonaws.com/{$coverKey}?X-Amz-Signature=redirect"
            );

        // Endpoint direto redireciona para a URL assinada no provedor (sem proxy pelo PHP)
        $this->get("/api/v1/books/{$book->id}/cover")
            ->assertRedirect("https://estante-bucket.s3.us-east-1.amazonaws.com/{$coverKey}?X-Amz-Signature=redirect");

        $this->get("/api/v1/movies/{$movie->id}/poster")
            ->assertRedirect("https://estante-bucket.s3.us-east-1.amazonaws.com/{$posterKey}?X-Amz-Signature=redirect");
    }

    public function test_external_urls_are_preserved_without_s3_signing(): void
    {
        Storage::fake('s3');
        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.bucket' => 'estante-bucket',
        ]);

        $externalCover = 'https://books.google.com/books/content?id=abc123';
        $book = Book::create([
            'title' => 'Livro Externo',
            'author' => 'Autor',
            'cover_path' => $externalCover,
            'status' => 'want_to_read',
        ]);

        $this->getJson("/api/v1/books/{$book->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.cover_url', $externalCover);
    }

    public function test_blocks_xss_schemes_and_path_traversal_on_media_paths(): void
    {
        Storage::fake('s3');
        config(['filesystems.default' => 's3']);

        $xssBook = Book::create([
            'title' => 'XSS Test',
            'author' => 'Tester',
            'cover_path' => 'javascript:alert(document.cookie)',
            'status' => 'want_to_read',
        ]);

        $traversalBook = Book::create([
            'title' => 'Traversal Test',
            'author' => 'Tester',
            'cover_path' => '../../etc/passwd',
            'status' => 'want_to_read',
        ]);

        $this->getJson("/api/v1/books/{$xssBook->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.cover_url', null);

        $this->getJson("/api/v1/books/{$traversalBook->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.cover_url', null);

        $this->get("/api/v1/books/{$xssBook->id}/cover")->assertStatus(404);
        $this->get("/api/v1/books/{$traversalBook->id}/cover")->assertStatus(404);
    }

    public function test_never_falls_back_to_permanent_s3_url_when_signing_fails(): void
    {
        $fakeS3 = Storage::fake('s3');
        $fakeS3->buildTemporaryUrlsUsing(function (): string {
            throw new RuntimeException('Signing error');
        });

        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.bucket' => 'estante-bucket',
            'filesystems.disks.s3.region' => 'us-east-1',
        ]);

        $key = "covers/{$this->user->id}/fail.jpg";
        Storage::disk('s3')->put($key, 'content');

        $book = Book::create([
            'title' => 'Falha S3',
            'author' => 'Autor',
            'cover_path' => $key,
            'status' => 'reading',
        ]);

        // Resource retorna null em vez de expor URL permanente
        $this->getJson("/api/v1/books/{$book->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.cover_url', null);

        // Endpoint direto retorna 503 em vez de redirecionar para URL não assinada
        $this->get("/api/v1/books/{$book->id}/cover")->assertStatus(503);
    }

    public function test_user_b_cannot_access_user_a_s3_media_endpoints(): void
    {
        Storage::fake('local');
        Storage::fake('s3');
        Storage::disk('s3')->put("covers/{$this->user->id}/privado.jpg", 'img');

        $book = Book::create([
            'title' => 'Privado',
            'author' => 'Autor',
            'cover_path' => "covers/{$this->user->id}/privado.jpg",
            'status' => 'reading',
        ]);

        $otherUser = User::factory()->create();
        Sanctum::actingAs($otherUser);

        $this->getJson("/api/v1/books/{$book->id}/cover")->assertStatus(404);
    }

    public function test_media_url_service_honors_custom_interface_binding(): void
    {
        $customGenerator = new class implements TemporaryUrlGeneratorInterface
        {
            public function generate(string $key, ?\DateTimeInterface $expiresAt = null, array $options = []): string
            {
                return "https://custom-provider.test/{$key}?token=custom";
            }

            public function extractOwnedObjectKey(string $url): ?string
            {
                return null;
            }
        };

        $this->app->instance(TemporaryUrlGeneratorInterface::class, $customGenerator);
        $this->app->forgetInstance(MediaUrlService::class);

        config(['filesystems.default' => 's3']);
        Storage::fake('local');

        $book = Book::create([
            'title' => 'DIP Test',
            'author' => 'Robert C. Martin',
            'cover_path' => "covers/{$this->user->id}/clean.jpg",
            'status' => 'read',
        ]);

        $this->getJson("/api/v1/books/{$book->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.cover_url', "https://custom-provider.test/covers/{$this->user->id}/clean.jpg?token=custom");
    }
}
