<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compartilhamento de posts (Comunidade).
 *
 * Adiciona a visibilidade às escritas e a todas as resenhas:
 * - is_public: false = só o dono vê (padrão); true = aparece na Comunidade para todos.
 * - published_at: quando o post foi tornado público (ordena o feed).
 *
 * Tudo que já existe continua privado.
 */
return new class extends Migration
{
    /**
     * Tabelas que passam a ter visibilidade.
     */
    private array $tables = [
        'writing_entries',
        'reviews',
        'movie_reviews',
        'series_reviews',
        'season_reviews',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->boolean('is_public')->default(false);
                $blueprint->timestamp('published_at')->nullable();

                $blueprint->index(['is_public', 'published_at']);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropIndex(['is_public', 'published_at']);
                $blueprint->dropColumn(['is_public', 'published_at']);
            });
        }
    }
};
