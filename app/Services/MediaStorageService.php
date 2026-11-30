<?php

namespace App\Services;

use App\Contracts\TemporaryUrlGeneratorInterface;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class MediaStorageService
{
    public function __construct(
        private readonly TemporaryUrlGeneratorInterface $temporaryUrlGenerator,
    ) {}

    public function targetDisk(): string
    {
        $configured = config('filesystems.default');

        return is_string($configured) && $configured !== '' ? $configured : 's3';
    }

    public function directoryFor(string $folder, int|string $userId, ?string $disk = null): string
    {
        $resolvedDisk = $disk ?? $this->targetDisk();
        $trimmedFolder = trim($folder, '/');
        $prefix = $resolvedDisk === 'local' ? "private/{$trimmedFolder}" : $trimmedFolder;

        return "{$prefix}/{$userId}";
    }

    public function storeUploadedFile(UploadedFile $file, string $folder, int|string $userId): string
    {
        $disk = $this->targetDisk();
        $directory = $this->directoryFor($folder, $userId, $disk);
        $path = $file->store($directory, $disk);

        if ($path === false || $path === '') {
            throw new RuntimeException("Falha ao armazenar arquivo no disco '{$disk}'.");
        }

        return $path;
    }

    public function storeContents(string $contents, string $folder, int|string $userId, string $filename): string
    {
        $disk = $this->targetDisk();
        $path = $this->directoryFor($folder, $userId, $disk).'/'.ltrim($filename, '/');

        if (! Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException("Falha ao armazenar conteúdo no disco '{$disk}'.");
        }

        return $path;
    }

    public function delete(?string $storedPath): void
    {
        if ($storedPath === null) {
            return;
        }

        $trimmed = trim($storedPath);
        if ($trimmed === '') {
            return;
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $trimmed) === 1) {
            $ownedKey = $this->temporaryUrlGenerator->extractOwnedObjectKey($trimmed);
            if ($ownedKey !== null) {
                $this->deleteFromDisk('s3', $ownedKey);
            }

            return;
        }

        if ($this->containsUnsafePathSegments($trimmed)) {
            return;
        }

        $normalized = ltrim(str_replace('\\', '/', $trimmed), '/');

        if (Storage::disk('local')->exists($normalized)) {
            Storage::disk('local')->delete($normalized);
        }

        if ($this->shouldTouchS3($normalized)) {
            $this->deleteFromDisk('s3', $normalized);
        }
    }

    public function deleteUserMedia(int|string $userId): void
    {
        Storage::disk('local')->deleteDirectory("private/covers/{$userId}");
        Storage::disk('local')->deleteDirectory("private/posters/{$userId}");

        if ($this->isS3DiskUsable()) {
            try {
                Storage::disk('s3')->deleteDirectory("covers/{$userId}");
                Storage::disk('s3')->deleteDirectory("posters/{$userId}");
            } catch (Throwable $e) {
                Log::warning('Falha ao remover diretório de mídia do usuário no S3.', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function shouldTouchS3(string $normalizedPath): bool
    {
        if ($this->targetDisk() === 's3') {
            return true;
        }

        if (str_starts_with($normalizedPath, 'private/')) {
            return false;
        }

        return $this->isS3DiskUsable();
    }

    private function isS3DiskUsable(): bool
    {
        if ($this->targetDisk() === 's3') {
            return true;
        }

        if (app()->runningUnitTests()) {
            try {
                return Storage::disk('s3') instanceof LocalFilesystemAdapter;
            } catch (Throwable) {
                return false;
            }
        }

        return filled(config('filesystems.disks.s3.bucket'))
            && filled(config('filesystems.disks.s3.region'));
    }

    private function deleteFromDisk(string $disk, string $path): void
    {
        try {
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        } catch (Throwable $e) {
            Log::warning('Falha ao remover arquivo de mídia do storage.', [
                'disk' => $disk,
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function containsUnsafePathSegments(string $path): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return true;
        }

        $normalized = str_replace('\\', '/', $path);
        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '.' || $segment === '..') {
                return true;
            }
        }

        return false;
    }
}
