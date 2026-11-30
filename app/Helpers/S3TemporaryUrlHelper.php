<?php

namespace App\Helpers;

use App\Contracts\TemporaryUrlGeneratorInterface;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class S3TemporaryUrlHelper implements TemporaryUrlGeneratorInterface
{
    private const DEFAULT_EXPIRATION_MINUTES = 15;

    private const MAX_EXPIRATION_MINUTES = 10080; // 7 dias (limite máximo do AWS SigV4)

    public function __construct(
        private readonly string $disk = 's3',
    ) {}

    /**
     * {@inheritDoc}
     */
    public function generate(string $key, ?DateTimeInterface $expiresAt = null, array $options = []): string
    {
        $sanitizedKey = $this->sanitizeKey($key);
        $expiration = $this->resolveExpiration($expiresAt);

        try {
            return Storage::disk($this->disk)->temporaryUrl($sanitizedKey, $expiration, $options);
        } catch (Throwable $e) {
            Log::error('Falha ao gerar URL temporária no provedor S3.', [
                'disk' => $this->disk,
                'key' => $sanitizedKey,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException(
                'Não foi possível gerar o link temporário da imagem no provedor de armazenamento.',
                0,
                $e
            );
        }
    }

    /**
     * {@inheritDoc}
     */
    public function extractOwnedObjectKey(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $rawPath = (string) ($parts['path'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || $rawPath === '') {
            return null;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $decodedPath = rawurldecode($rawPath);

        $candidate = $this->matchConfiguredBaseUrl($host, $port, $decodedPath)
            ?? $this->matchBucketOrEndpoint($host, $port, $decodedPath);

        if ($candidate === null) {
            return null;
        }

        return $this->trySanitizeKey($candidate);
    }

    private function matchConfiguredBaseUrl(string $host, ?int $port, string $decodedPath): ?string
    {
        $configuredUrl = config("filesystems.disks.{$this->disk}.url");
        if (! is_string($configuredUrl) || trim($configuredUrl) === '') {
            return null;
        }

        $baseParts = parse_url(trim($configuredUrl));
        if (! is_array($baseParts)) {
            return null;
        }

        $baseHost = strtolower((string) ($baseParts['host'] ?? ''));
        $basePort = isset($baseParts['port']) ? (int) $baseParts['port'] : null;
        if ($baseHost === '' || $host !== $baseHost || $port !== $basePort) {
            return null;
        }

        $basePath = trim((string) ($baseParts['path'] ?? ''), '/');
        $trimmedPath = ltrim($decodedPath, '/');

        if ($basePath !== '') {
            if (! str_starts_with($trimmedPath, $basePath.'/')) {
                return null;
            }

            return substr($trimmedPath, strlen($basePath) + 1);
        }

        return $trimmedPath;
    }

    private function matchBucketOrEndpoint(string $host, ?int $port, string $decodedPath): ?string
    {
        $bucket = trim((string) config("filesystems.disks.{$this->disk}.bucket", ''));
        if ($bucket === '') {
            return null;
        }

        $trimmedPath = ltrim($decodedPath, '/');
        $quotedBucket = preg_quote(strtolower($bucket), '/');

        // 1. Virtual-hosted-style AWS S3: https://{bucket}.s3.{region}.amazonaws.com/{key}
        if (preg_match("/^{$quotedBucket}\\.s3([.-][a-z0-9-]+)*\\.amazonaws\\.com$/i", $host) === 1) {
            return $trimmedPath;
        }

        // 2. Path-style AWS S3: https://s3.{region}.amazonaws.com/{bucket}/{key}
        if (preg_match('/^s3([.-][a-z0-9-]+)*\.amazonaws\.com$/i', $host) === 1) {
            return $this->stripBucketPrefix($trimmedPath, $bucket);
        }

        // 3. Endpoint customizado compatível com S3 (MinIO, R2, Spaces, Supabase Storage, etc.)
        $endpoint = config("filesystems.disks.{$this->disk}.endpoint");
        if (is_string($endpoint) && trim($endpoint) !== '') {
            $endpointParts = parse_url(trim($endpoint));
            if (is_array($endpointParts)) {
                $endpointHost = strtolower((string) ($endpointParts['host'] ?? ''));
                $endpointPort = isset($endpointParts['port']) ? (int) $endpointParts['port'] : null;

                if ($endpointHost !== '' && $port === $endpointPort) {
                    if ($host === $endpointHost) {
                        return $this->stripBucketPrefix($trimmedPath, $bucket);
                    }

                    if ($host === strtolower($bucket).'.'.$endpointHost) {
                        return $trimmedPath;
                    }
                }
            }
        }

        return null;
    }

    private function stripBucketPrefix(string $path, string $bucket): ?string
    {
        $prefix = $bucket.'/';
        if (! str_starts_with($path, $prefix)) {
            return null;
        }

        return substr($path, strlen($prefix));
    }

    private function sanitizeKey(string $key): string
    {
        $sanitized = $this->trySanitizeKey($key);
        if ($sanitized === null) {
            throw new InvalidArgumentException('Chave de objeto S3 inválida ou insegura.');
        }

        return $sanitized;
    }

    private function trySanitizeKey(string $key): ?string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $key) === 1) {
            return null;
        }

        $normalized = str_replace('\\', '/', trim($key));
        $normalized = ltrim($normalized, '/');

        if ($normalized === '') {
            return null;
        }

        $segments = [];
        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '') {
                continue;
            }
            if ($segment === '.' || $segment === '..') {
                return null;
            }
            $segments[] = $segment;
        }

        if ($segments === []) {
            return null;
        }

        return implode('/', $segments);
    }

    private function resolveExpiration(?DateTimeInterface $expiresAt): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        if ($expiresAt !== null) {
            $target = CarbonImmutable::instance($expiresAt);
            if ($target->lessThanOrEqualTo($now)) {
                throw new InvalidArgumentException('A data de expiração do link temporário deve estar no futuro.');
            }
            if ($now->diffInMinutes($target, false) > self::MAX_EXPIRATION_MINUTES) {
                throw new InvalidArgumentException('A expiração do link temporário não pode exceder 7 dias.');
            }

            return $target;
        }

        $configuredMinutes = (int) config(
            "filesystems.disks.{$this->disk}.temporary_url_expiration",
            self::DEFAULT_EXPIRATION_MINUTES
        );

        $minutes = min(self::MAX_EXPIRATION_MINUTES, max(1, $configuredMinutes));

        return $now->addMinutes($minutes);
    }
}
