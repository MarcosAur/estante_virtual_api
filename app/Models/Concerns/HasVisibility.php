<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Visibilidade de um post (escrita ou resenha).
 *
 * - is_public = false: só o dono enxerga (padrão).
 * - is_public = true: aparece no feed da Comunidade para todos os usuários.
 *
 * published_at é preenchido automaticamente quando o post vira público
 * e limpo quando volta a ser privado.
 */
trait HasVisibility
{
    public function initializeHasVisibility(): void
    {
        $this->mergeFillable(['is_public']);
        $this->mergeCasts([
            'is_public' => 'boolean',
            'published_at' => 'datetime',
        ]);
    }

    public static function bootHasVisibility(): void
    {
        static::saving(function ($model) {
            if (! $model->isDirty('is_public')) {
                return;
            }

            $model->published_at = $model->is_public ? now() : null;
        });
    }

    /**
     * Posts públicos de qualquer usuário, ignorando o isolamento por dono.
     * Use apenas em listagens somente leitura (feed da Comunidade).
     */
    public function scopePublicFeed(Builder $query): Builder
    {
        return $query
            ->withoutGlobalScope('owned_by_user')
            ->where($this->getTable().'.is_public', true);
    }
}
