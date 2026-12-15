<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MovieReview;
use App\Models\Review;
use App\Models\SeasonReview;
use App\Models\SeriesReview;
use App\Models\WritingEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Feed da Comunidade: posts públicos (escritas e resenhas) de todos os usuários.
 *
 * É somente leitura. Editar e excluir continuam restritos ao dono pelas rotas normais,
 * que mantêm o isolamento por usuário. Aqui nunca expomos o e-mail do autor.
 */
class CommunityFeedController extends Controller
{
    private const TYPES = [
        'writing',
        'book_review',
        'movie_review',
        'series_review',
        'season_review',
    ];

    private const FILTERS = [
        'all' => self::TYPES,
        'writings' => ['writing'],
        'reviews' => ['book_review', 'movie_review', 'series_review', 'season_review'],
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::FILTERS))],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $filter = $validated['type'] ?? 'all';
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 15);

        // Cada tipo fica numa tabela diferente: buscamos os mais recentes de cada uma
        // (o suficiente para cobrir a página pedida), juntamos e ordenamos por data.
        $needed = $page * $perPage;
        $total = 0;
        $items = collect();

        foreach (self::FILTERS[$filter] as $type) {
            $query = $this->queryFor($type);
            $total += (clone $query)->count();

            $items = $items->concat(
                $query
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->limit($needed)
                    ->get()
                    ->map(fn (Model $post) => $this->present($type, $post))
            );
        }

        $data = $items
            ->sortByDesc(fn (array $item) => $item['published_at'].'|'.$item['id'])
            ->slice(($page - 1) * $perPage, $perPage)
            ->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    /**
     * Consulta de posts públicos de um tipo, com o autor (só id e nome)
     * e o item resenhado. Os relacionamentos também ignoram o isolamento por dono,
     * mas só para ler título/autor do item; se o item foi excluído, o post não aparece.
     */
    private function queryFor(string $type): Builder
    {
        $unscoped = fn ($query) => $query->withoutGlobalScope('owned_by_user');
        $author = ['user' => fn ($query) => $query->select('id', 'name')];

        return match ($type) {
            'writing' => WritingEntry::query()
                ->publicFeed()
                ->with($author),

            'book_review' => Review::query()
                ->publicFeed()
                ->whereHas('book', $unscoped)
                ->with($author + ['book' => $unscoped]),

            'movie_review' => MovieReview::query()
                ->publicFeed()
                ->whereHas('movie', $unscoped)
                ->with($author + ['movie' => $unscoped]),

            'series_review' => SeriesReview::query()
                ->publicFeed()
                ->whereHas('series', $unscoped)
                ->with($author + ['series' => $unscoped]),

            'season_review' => SeasonReview::query()
                ->publicFeed()
                ->whereHas('season', fn ($query) => $query
                    ->withoutGlobalScope('owned_by_user')
                    ->whereHas('series', $unscoped))
                ->with($author + [
                    'season' => fn ($query) => $query
                        ->withoutGlobalScope('owned_by_user')
                        ->with(['series' => $unscoped]),
                ]),
        };
    }

    /**
     * Formato único para qualquer tipo de post no feed.
     */
    private function present(string $type, Model $post): array
    {
        $base = [
            'id' => $post->id,
            'type' => $type,
            'title' => $post->title,
            'body' => $post->body,
            'published_at' => ($post->published_at ?? $post->created_at)?->toISOString(),
            'author' => [
                'id' => $post->user?->id,
                'name' => $post->user?->name ?? 'Usuário',
            ],
            'is_mine' => (string) $post->user_id === (string) Auth::id(),
            'rating' => null,
            'has_spoiler' => false,
            'subject' => null,
            'writing' => null,
        ];

        if ($type === 'writing') {
            $base['writing'] = [
                'kind' => $post->kind,
                'mood' => $post->mood,
                'source_label' => $post->source_label,
                'entry_date' => $post->entry_date?->format('Y-m-d'),
            ];

            return $base;
        }

        $base['rating'] = $post->rating !== null ? (float) $post->rating : null;
        $base['has_spoiler'] = (bool) $post->has_spoiler;
        $base['subject'] = match ($type) {
            'book_review' => [
                'title' => $post->book?->title,
                'subtitle' => $post->book?->author,
            ],
            'movie_review' => [
                'title' => $post->movie?->title,
                'subtitle' => $this->join([$post->movie?->director, $post->movie?->year]),
            ],
            'series_review' => [
                'title' => $post->series?->title,
                'subtitle' => $post->series?->director,
            ],
            'season_review' => [
                'title' => $post->season?->series?->title,
                'subtitle' => $this->join([
                    $post->season ? 'Temporada '.$post->season->season_number : null,
                    $post->season?->title,
                ]),
            ],
        };

        return $base;
    }

    private function join(array $parts): ?string
    {
        $parts = array_values(array_filter($parts, fn ($part) => $part !== null && $part !== ''));

        return $parts ? implode(' · ', $parts) : null;
    }
}
