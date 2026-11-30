<?php

namespace Tests\Unit;

use App\Contracts\TemporaryUrlGeneratorInterface;
use App\Helpers\S3TemporaryUrlHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class S3TemporaryUrlHelperTest extends TestCase
{
    public function test_helper_implements_interface_and_is_bound_in_container(): void
    {
        $resolved = $this->app->make(TemporaryUrlGeneratorInterface::class);

        $this->assertInstanceOf(S3TemporaryUrlHelper::class, $resolved);
    }

    public function test_generates_temporary_url_with_default_expiration(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00'));

        try {
            Storage::fake('s3');
            config(['filesystems.disks.s3.temporary_url_expiration' => 20]);

            $helper = new S3TemporaryUrlHelper('s3');
            $url = $helper->generate('/covers/1/capa.jpg');

            $expectedTimestamp = CarbonImmutable::now()->addMinutes(20)->getTimestamp();
            $this->assertStringContainsString('covers/1/capa.jpg', $url);
            $this->assertStringContainsString("expiration={$expectedTimestamp}", $url);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_generates_temporary_url_with_explicit_expiration(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00'));

        try {
            Storage::fake('s3');
            $expiresAt = CarbonImmutable::now()->addMinutes(45);

            $helper = new S3TemporaryUrlHelper('s3');
            $url = $helper->generate('posters/9/poster.png', $expiresAt);

            $this->assertStringContainsString("expiration={$expiresAt->getTimestamp()}", $url);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_rejects_path_traversal_and_invalid_keys(): void
    {
        Storage::fake('s3');
        $helper = new S3TemporaryUrlHelper('s3');

        foreach (['', '   ', '../secret.jpg', 'covers/../../etc/passwd', "covers/1/bad\0.jpg", './covers/a.jpg'] as $invalidKey) {
            try {
                $helper->generate($invalidKey);
                $this->fail("Esperava InvalidArgumentException para chave '{$invalidKey}'.");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_rejects_past_or_excessive_expiration(): void
    {
        Storage::fake('s3');
        $helper = new S3TemporaryUrlHelper('s3');

        $this->expectException(InvalidArgumentException::class);
        $helper->generate('covers/1/a.jpg', CarbonImmutable::now()->subMinute());
    }

    public function test_rejects_expiration_above_seven_days(): void
    {
        Storage::fake('s3');
        $helper = new S3TemporaryUrlHelper('s3');

        $this->expectException(InvalidArgumentException::class);
        $helper->generate('covers/1/a.jpg', CarbonImmutable::now()->addDays(8));
    }

    public function test_extracts_owned_object_key_from_aws_and_custom_urls(): void
    {
        config([
            'filesystems.disks.s3.bucket' => 'estante-bucket',
            'filesystems.disks.s3.url' => 'https://cdn.estante.app/media',
            'filesystems.disks.s3.endpoint' => 'https://minio.internal:9000',
        ]);

        $helper = new S3TemporaryUrlHelper('s3');

        // Virtual-hosted AWS S3
        $this->assertSame(
            'covers/10/livro.jpg',
            $helper->extractOwnedObjectKey('https://estante-bucket.s3.us-east-1.amazonaws.com/covers/10/livro.jpg')
        );

        // Path-style AWS S3
        $this->assertSame(
            'posters/10/filme.png',
            $helper->extractOwnedObjectKey('https://s3.sa-east-1.amazonaws.com/estante-bucket/posters/10/filme.png')
        );

        // Configured AWS_URL (CloudFront / CDN with prefix)
        $this->assertSame(
            'covers/10/livro.jpg',
            $helper->extractOwnedObjectKey('https://cdn.estante.app/media/covers/10/livro.jpg')
        );

        // Custom S3-compatible endpoint (MinIO / R2)
        $this->assertSame(
            'covers/10/livro.jpg',
            $helper->extractOwnedObjectKey('https://minio.internal:9000/estante-bucket/covers/10/livro.jpg')
        );
    }

    public function test_returns_null_for_external_spoofed_or_unsafe_urls(): void
    {
        config([
            'filesystems.disks.s3.bucket' => 'estante-bucket',
            'filesystems.disks.s3.url' => null,
            'filesystems.disks.s3.endpoint' => null,
        ]);

        $helper = new S3TemporaryUrlHelper('s3');

        $this->assertNull($helper->extractOwnedObjectKey('https://books.google.com/books/content?id=123'));
        $this->assertNull($helper->extractOwnedObjectKey('https://image.tmdb.org/t/p/w500/poster.jpg'));
        $this->assertNull($helper->extractOwnedObjectKey('https://evil.com/estante-bucket/covers/1/a.jpg'));
        $this->assertNull($helper->extractOwnedObjectKey('https://estante-bucket.s3.amazonaws.com/covers/%2e%2e/secret.jpg'));
        $this->assertNull($helper->extractOwnedObjectKey('javascript:alert(1)'));
    }

    public function test_wraps_storage_provider_failures_in_runtime_exception(): void
    {
        $fake = Storage::fake('s3');
        $fake->buildTemporaryUrlsUsing(function (): string {
            throw new RuntimeException('AWS SDK error');
        });

        $helper = new S3TemporaryUrlHelper('s3');

        $this->expectException(RuntimeException::class);
        $helper->generate('covers/1/capa.jpg');
    }
}
