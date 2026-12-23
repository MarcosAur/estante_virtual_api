<?php

namespace App\Http\Resources;

use App\Services\MediaUrlService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MovieReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'movie_id' => $this->movie_id,
            'rating' => (float) $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'has_spoiler' => (bool) $this->has_spoiler,
            'is_public' => (bool) $this->is_public,
            'published_at' => $this->published_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'movie' => $this->whenLoaded('movie', function () {
                return [
                    'id' => $this->movie->id,
                    'title' => $this->movie->title,
                    'director' => $this->movie->director,
                    'poster_path' => $this->movie->poster_path,
                    'poster_url' => app(MediaUrlService::class)->resolveDisplayUrl(
                        $this->movie->poster_path,
                        "/api/v1/movies/{$this->movie->id}/poster?v=".$this->movie->updated_at?->timestamp
                    ),
                ];
            }),
        ];
    }
}
