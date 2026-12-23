<?php

namespace App\Http\Resources;

use App\Services\MediaUrlService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeriesReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'series_id' => $this->series_id,
            'rating' => (float) $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'has_spoiler' => (bool) $this->has_spoiler,
            'is_public' => (bool) $this->is_public,
            'published_at' => $this->published_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'series' => $this->whenLoaded('series', function () {
                return [
                    'id' => $this->series->id,
                    'title' => $this->series->title,
                    'director' => $this->series->director,
                    'poster_path' => $this->series->poster_path,
                    'poster_url' => app(MediaUrlService::class)->resolveDisplayUrl(
                        $this->series->poster_path,
                        "/api/v1/series/{$this->series->id}/poster?v=" . $this->series->updated_at?->timestamp
                    ),
                ];
            }),
        ];
    }
}
