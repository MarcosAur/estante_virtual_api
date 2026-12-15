<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SeriesReviewStoreRequest;
use App\Http\Resources\SeriesReviewResource;
use App\Models\Series;
use App\Models\SeriesReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SeriesReviewController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 10)));
        $reviews = SeriesReview::with('series')->latest()->paginate($perPage);

        return SeriesReviewResource::collection($reviews);
    }

    public function show(Series $series): SeriesReviewResource|JsonResponse
    {
        $review = $series->review;

        if (! $review) {
            return response()->json(['message' => 'Resenha não encontrada para esta série.'], 404);
        }

        return new SeriesReviewResource($review->load('series'));
    }

    public function storeOrUpdate(SeriesReviewStoreRequest $request, Series $series): SeriesReviewResource
    {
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

        $review = SeriesReview::updateOrCreate(
            ['series_id' => $series->id],
            $attributes
        );

        return new SeriesReviewResource($review->load('series'));
    }

    public function destroy(Series $series): JsonResponse
    {
        $review = $series->review;

        if (! $review) {
            return response()->json(['message' => 'Resenha não encontrada.'], 404);
        }

        $review->delete();

        return response()->json(['message' => 'Resenha removida com sucesso.']);
    }
}
