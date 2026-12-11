<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SeriesStatusRequest;
use App\Http\Requests\SeriesStoreRequest;
use App\Http\Requests\SeriesUpdateRequest;
use App\Http\Resources\SeriesResource;
use App\Models\Series;
use App\Services\MediaStorageService;
use App\Services\MediaUrlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SeriesController extends Controller
{
    public function __construct(
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Series::select([
            'id', 'user_id', 'title', 'director', 'genre', 'poster_path',
            'status', 'started_at', 'finished_at', 'created_at', 'updated_at',
        ])->with([
            'tags:id,name,color',
            'review:id,series_id,rating,title,has_spoiler',
            'seasons:id,series_id,season_number,episodes_count,current_episode,status,release_year',
            'seasons.review:id,season_id,rating',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('q')) {
            $q = $request->query('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('director', 'like', "%{$q}%")
                    ->orWhere('genre', 'like', "%{$q}%");
            });
        }

        if ($request->filled('tag')) {
            $tag = $request->query('tag');
            $query->whereHas('tags', function ($sub) use ($tag) {
                $sub->where('tags.id', $tag)
                    ->orWhere('tags.name', $tag);
            });
        }

        if ($request->filled('rating')) {
            $minRating = (float) $request->query('rating');
            $query->whereHas('review', function ($sub) use ($minRating) {
                $sub->where('rating', '>=', $minRating);
            });
        }

        $sort = $request->query('sort', 'recent');
        switch ($sort) {
            case 'title_asc':
            case 'title':
                $query->orderBy('title', 'asc');
                break;
            case 'title_desc':
                $query->orderBy('title', 'desc');
                break;
            case 'director':
                $query->orderBy('director', 'asc');
                break;
            case 'recent':
            default:
                $query->latest();
                break;
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 10)));
        $series = $query->paginate($perPage);

        return SeriesResource::collection($series);
    }

    public function store(SeriesStoreRequest $request): JsonResponse
    {
        $data = $request->safe()->except(['tag_ids', 'poster', 'seasons']);

        if (($data['status'] ?? null) === 'watching' && empty($data['started_at'])) {
            $data['started_at'] = now()->toDateString();
        }
        if (($data['status'] ?? null) === 'watched' && empty($data['finished_at'])) {
            $data['finished_at'] = now()->toDateString();
        }

        $series = Series::create($data);

        if ($request->hasFile('poster')) {
            $path = $this->mediaStorage->storeUploadedFile($request->file('poster'), 'series-posters', $series->user_id);
            $series->update(['poster_path' => $path]);
        }

        if ($request->has('tag_ids') && is_array($request->tag_ids)) {
            $series->tags()->sync($request->tag_ids);
        }

        if ($request->has('seasons') && is_array($request->seasons)) {
            foreach ($request->seasons as $seasonData) {
                $series->seasons()->create([
                    'season_number' => $seasonData['season_number'],
                    'title' => $seasonData['title'] ?? null,
                    'episodes_count' => $seasonData['episodes_count'],
                    'release_year' => $seasonData['release_year'] ?? null,
                    'status' => 'want_to_watch',
                    'current_episode' => 0,
                ]);
            }
        }

        return (new SeriesResource($series->load(['tags', 'review', 'seasons.review'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Series $series): SeriesResource
    {
        return new SeriesResource($series->load(['tags', 'review', 'seasons.review', 'seasons.episodeLogs']));
    }

    public function update(SeriesUpdateRequest $request, Series $series): SeriesResource
    {
        $data = $request->safe()->except(['tag_ids', 'poster']);

        if (($data['status'] ?? null) === 'watching' && empty($data['started_at']) && empty($series->started_at)) {
            $data['started_at'] = now()->toDateString();
        }
        if (($data['status'] ?? null) === 'watched' && empty($data['finished_at']) && empty($series->finished_at)) {
            $data['finished_at'] = now()->toDateString();
        }

        $series->update($data);

        if ($request->hasFile('poster')) {
            $oldPath = $series->poster_path;
            $path = $this->mediaStorage->storeUploadedFile($request->file('poster'), 'series-posters', $series->user_id);
            $series->update(['poster_path' => $path]);

            if ($oldPath && $oldPath !== $path) {
                $this->mediaStorage->delete($oldPath);
            }
        }

        if ($request->has('tag_ids')) {
            $series->tags()->sync($request->tag_ids ?: []);
        }

        return new SeriesResource($series->fresh(['tags', 'review', 'seasons.review', 'seasons.episodeLogs']));
    }

    public function destroy(Series $series): JsonResponse
    {
        $series->delete();

        return response()->json(['message' => 'Série removida com sucesso.']);
    }

    public function updateStatus(SeriesStatusRequest $request, Series $series): SeriesResource
    {
        $status = $request->status;
        $startedAt = $series->started_at;
        $finishedAt = $request->finished_at ?: $series->finished_at;

        if ($status === 'watching' && ! $startedAt) {
            $startedAt = now()->toDateString();
        }

        if ($status === 'watched' && ! $finishedAt) {
            $finishedAt = now()->toDateString();
        }

        $series->update([
            'status' => $status,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
        ]);

        return new SeriesResource($series->fresh(['tags', 'review', 'seasons.review', 'seasons.episodeLogs']));
    }

    public function uploadPoster(Request $request, Series $series): SeriesResource
    {
        $request->validate([
            'poster' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
        ], [
            'poster.required' => 'O arquivo de pôster é obrigatório.',
            'poster.max' => 'O pôster não pode ultrapassar o tamanho máximo de 5 MB.',
            'poster.image' => 'O arquivo de pôster deve ser uma imagem válida.',
            'poster.mimes' => 'O pôster deve estar nos formatos PNG, JPG ou JPEG.',
        ]);

        $oldPath = $series->poster_path;
        $path = $this->mediaStorage->storeUploadedFile($request->file('poster'), 'series-posters', $series->user_id);
        $series->update(['poster_path' => $path]);

        if ($oldPath && $oldPath !== $path) {
            $this->mediaStorage->delete($oldPath);
        }

        return new SeriesResource($series->fresh(['tags', 'review', 'seasons.review', 'seasons.episodeLogs']));
    }

    public function deletePoster(Series $series): SeriesResource
    {
        $this->mediaStorage->delete($series->poster_path);

        $series->update(['poster_path' => null]);

        return new SeriesResource($series->fresh(['tags', 'review', 'seasons.review', 'seasons.episodeLogs']));
    }

    public function getPoster(Series $series, MediaUrlService $mediaUrlService)
    {
        return $mediaUrlService->resolveImageResponse($series->poster_path, 'Pôster não encontrado.');
    }
}
