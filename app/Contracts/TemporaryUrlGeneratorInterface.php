<?php

namespace App\Contracts;

use DateTimeInterface;

interface TemporaryUrlGeneratorInterface
{
    /**
     * Gera uma URL temporária assinada diretamente no provedor de armazenamento.
     *
     * @param  array<string, mixed>  $options
     */
    public function generate(string $key, ?DateTimeInterface $expiresAt = null, array $options = []): string;

    /**
     * Extrai a chave do objeto caso a URL pertença ao provedor configurado; retorna null caso contrário.
     */
    public function extractOwnedObjectKey(string $url): ?string;
}
