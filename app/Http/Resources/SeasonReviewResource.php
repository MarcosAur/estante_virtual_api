<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeasonReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'season_id' => $this->season_id,
            'rating' => (float) $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'has_spoiler' => (bool) $this->has_spoiler,
            'is_public' => (bool) $this->is_public,
            'published_at' => $this->published_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'season' => $this->whenLoaded('season', function () {
                return [
                    'id' => $this->season->id,
                    'season_number' => $this->season->season_number,
                    'title' => $this->season->title,
                    'release_year' => $this->season->release_year,
                    'series_id' => $this->season->series_id,
                    'series_title' => $this->season->series?->title,
                    'series_director' => $this->season->series?->director,
                ];
            }),
        ];
    }
}
