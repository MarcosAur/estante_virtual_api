<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SeasonReviewStoreRequest;
use App\Http\Resources\SeasonReviewResource;
use App\Models\Season;
use App\Models\SeasonReview;
use App\Models\Series;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SeasonReviewController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 10)));
        $reviews = SeasonReview::with('season.series')->latest()->paginate($perPage);

        return SeasonReviewResource::collection($reviews);
    }

    public function show(Series $series, Season $season): SeasonReviewResource|JsonResponse
    {
        $this->ensureSeasonBelongsToSeries($series, $season);

        $review = $season->review;

        if (! $review) {
            return response()->json(['message' => 'Avaliação não encontrada para esta temporada.'], 404);
        }

        return new SeasonReviewResource($review->load('season.series'));
    }

    public function storeOrUpdate(SeasonReviewStoreRequest $request, Series $series, Season $season): SeasonReviewResource
    {
        $this->ensureSeasonBelongsToSeries($series, $season);

        $attributes = [
            'rating' => $request->rating,
            'title' => $request->title,
            'body' => $request->body,
            'has_spoiler' => $request->boolean('has_spoiler', false),
        ];

        // Só altera a visibilidade se o front enviar o campo (padrão: privado)
        if ($request->has('is_public')) {
            $attributes['is_public'] = $request->boolean('is_public');
        }

        $review = SeasonReview::updateOrCreate(
            ['season_id' => $season->id],
            $attributes
        );

        return new SeasonReviewResource($review->load('season.series'));
    }

    public function destroy(Series $series, Season $season): JsonResponse
    {
        $this->ensureSeasonBelongsToSeries($series, $season);

        $review = $season->review;

        if (! $review) {
            return response()->json(['message' => 'Avaliação não encontrada.'], 404);
        }

        $review->delete();

        return response()->json(['message' => 'Avaliação removida com sucesso.']);
    }

    private function ensureSeasonBelongsToSeries(Series $series, Season $season): void
    {
        if ($season->series_id !== $series->id) {
            abort(404, 'Temporada não encontrada nesta série.');
        }
    }
}
