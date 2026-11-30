<?php

namespace App\Services;

use App\Contracts\TemporaryUrlGeneratorInterface;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MediaUrlService
{
    public function __construct(
        private readonly TemporaryUrlGeneratorInterface $temporaryUrlGenerator,
    ) {}

    /**
     * Resolve a URL pública/exibição da imagem para consumo pelo frontend.
     *
     * Imagens armazenadas no S3 (por caminho relativo ou URL do bucket) sempre
     * retornam um link temporário assinado gerado pelo provedor.
     */
    public function resolveDisplayUrl(?string $storedPath, string $fallbackApiEndpoint): ?string
    {
        if ($storedPath === null) {
            return null;
        }

        $trimmed = trim($storedPath);
        if ($trimmed === '') {
            return null;
        }

        if ($this->hasUriScheme($trimmed)) {
            if (! $this->isValidHttpUrl($trimmed)) {
                return null;
            }

            $ownedKey = $this->temporaryUrlGenerator->extractOwnedObjectKey($trimmed);
            if ($ownedKey !== null) {
                return $this->safeGenerateTemporaryUrl($ownedKey);
            }

            return $trimmed;
        }

        if ($this->containsUnsafePathSegments($trimmed)) {
            return null;
        }

        if (config('filesystems.default') === 's3') {
            if (Storage::disk('local')->exists($trimmed)) {
                return $fallbackApiEndpoint;
            }

            return $this->safeGenerateTemporaryUrl($trimmed);
        }

        if (! str_starts_with($trimmed, 'private/') && $this->isS3Available() && $this->s3ObjectExists($trimmed)) {
            return $this->safeGenerateTemporaryUrl($trimmed);
        }

        return $fallbackApiEndpoint;
    }

    /**
     * Resolve a resposta HTTP para endpoints diretos de mídia (/cover, /poster).
     */
    public function resolveImageResponse(?string $storedPath, string $notFoundMessage): Response
    {
        if ($storedPath === null || trim($storedPath) === '') {
            abort(404, $notFoundMessage);
        }

        $trimmed = trim($storedPath);

        if ($this->hasUriScheme($trimmed)) {
            if (! $this->isValidHttpUrl($trimmed)) {
                abort(404, $notFoundMessage);
            }

            $ownedKey = $this->temporaryUrlGenerator->extractOwnedObjectKey($trimmed);
            if ($ownedKey !== null) {
                return redirect()->away($this->generateTemporaryUrlOrAbort($ownedKey, $notFoundMessage));
            }

            return redirect()->away($trimmed);
        }

        if ($this->containsUnsafePathSegments($trimmed)) {
            abort(404, $notFoundMessage);
        }

        if (Storage::disk('local')->exists($trimmed)) {
            return Storage::disk('local')->response($trimmed);
        }

        if ($this->isS3Available() && $this->s3ObjectExists($trimmed)) {
            return redirect()->away($this->generateTemporaryUrlOrAbort($trimmed, $notFoundMessage));
        }

        abort(404, $notFoundMessage);
    }

    private function safeGenerateTemporaryUrl(string $key): ?string
    {
        try {
            return $this->temporaryUrlGenerator->generate($key);
        } catch (InvalidArgumentException|RuntimeException $e) {
            Log::warning('Não foi possível resolver URL temporária da mídia.', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function generateTemporaryUrlOrAbort(string $key, string $notFoundMessage): string
    {
        try {
            return $this->temporaryUrlGenerator->generate($key);
        } catch (InvalidArgumentException) {
            abort(404, $notFoundMessage);
        } catch (RuntimeException) {
            abort(503, 'Serviço de armazenamento temporariamente indisponível.');
        }
    }

    private function hasUriScheme(string $value): bool
    {
        return preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) === 1;
    }

    private function isValidHttpUrl(string $value): bool
    {
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true)
            && filter_var($value, FILTER_VALIDATE_URL) !== false;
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

    private function isS3Available(): bool
    {
        if (config('filesystems.default') === 's3') {
            return true;
        }

        if (filled(config('filesystems.disks.s3.bucket')) && filled(config('filesystems.disks.s3.region'))) {
            return true;
        }

        if (app()->runningUnitTests()) {
            try {
                return Storage::disk('s3') instanceof LocalFilesystemAdapter;
            } catch (Throwable) {
                return false;
            }
        }

        return false;
    }

    private function s3ObjectExists(string $path): bool
    {
        try {
            return Storage::disk('s3')->exists(ltrim(str_replace('\\', '/', $path), '/'));
        } catch (Throwable $e) {
            Log::warning('Falha ao verificar existência de objeto no S3.', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
