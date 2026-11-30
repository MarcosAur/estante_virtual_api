<?php

namespace Tests\Unit;

use App\Services\MediaStorageService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaStorageServiceTest extends TestCase
{
    public function test_target_disk_defaults_to_s3(): void
    {
        config(['filesystems.default' => 's3']);
        $service = app(MediaStorageService::class);

        $this->assertSame('s3', $service->targetDisk());
        $this->assertSame('covers/42', $service->directoryFor('covers', 42));
        $this->assertSame('private/covers/42', $service->directoryFor('covers', 42, 'local'));
    }

    public function test_delete_handles_owned_s3_url_and_preserves_external_url(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.bucket' => 'estante-bucket',
            'filesystems.disks.s3.region' => 'us-east-1',
        ]);

        Storage::disk('s3')->put('covers/10/livro.jpg', 'img');

        $service = app(MediaStorageService::class);
        $service->delete('https://estante-bucket.s3.us-east-1.amazonaws.com/covers/10/livro.jpg');

        Storage::disk('s3')->assertMissing('covers/10/livro.jpg');

        // External URLs should be ignored cleanly
        $service->delete('https://image.tmdb.org/t/p/w500/poster.jpg');
        $this->assertTrue(true);
    }

    public function test_delete_user_media_cleans_up_both_local_and_s3_directories(): void
    {
        Storage::fake('local');
        Storage::fake('s3');
        config(['filesystems.default' => 's3']);

        Storage::disk('local')->put('private/covers/7/old.jpg', 'old');
        Storage::disk('local')->put('private/posters/7/old.jpg', 'old');
        Storage::disk('s3')->put('covers/7/new.jpg', 'new');
        Storage::disk('s3')->put('posters/7/new.jpg', 'new');

        $service = app(MediaStorageService::class);
        $service->deleteUserMedia(7);

        Storage::disk('local')->assertMissing('private/covers/7/old.jpg');
        Storage::disk('local')->assertMissing('private/posters/7/old.jpg');
        Storage::disk('s3')->assertMissing('covers/7/new.jpg');
        Storage::disk('s3')->assertMissing('posters/7/new.jpg');
    }
}
