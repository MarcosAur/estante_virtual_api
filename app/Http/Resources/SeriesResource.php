<?php

namespace App\Http\Resources;

use App\Services\MediaUrlService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeriesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $posterUrl = app(MediaUrlService::class)->resolveDisplayUrl(
            $this->poster_path,
            "/api/v1/series/{$this->id}/poster?v=" . $this->updated_at?->timestamp
        );

        $seasonsLoaded = $this->relationLoaded('seasons');
        $seasons = $seasonsLoaded ? $this->seasons : collect();
        $totalEpisodes = (int) $seasons->sum('episodes_count');
        $watchedEpisodes = (int) $seasons->sum('current_episode');
        $progress = $totalEpisodes > 0
            ? min(100, (int) round(($watchedEpisodes / $totalEpisodes) * 100))
            : 0;

        $ratedSeasons = $seasons->filter(fn ($season) => $season->relationLoaded('review') && $season->review !== null);
        $seasonsAverageRating = $ratedSeasons->count() > 0
            ? round($ratedSeasons->avg(fn ($season) => (float) $season->review->rating), 1)
            : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'director' => $this->director,
            'genre' => $this->genre,
            'synopsis' => $this->synopsis,
            'poster_path' => $this->poster_path,
            'poster_url' => $posterUrl,
            'status' => $this->status,
            'started_at' => $this->started_at?->format('Y-m-d'),
            'finished_at' => $this->finished_at?->format('Y-m-d'),
            'seasons_count' => $seasonsLoaded ? $seasons->count() : ($this->seasons_count ?? 0),
            'total_episodes' => $totalEpisodes,
            'watched_episodes' => $watchedEpisodes,
            'progress_percentage' => $progress,
            'seasons_average_rating' => $seasonsAverageRating,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'seasons' => SeasonResource::collection($this->whenLoaded('seasons')),
            'review' => new SeriesReviewResource($this->whenLoaded('review')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
        ];
    }
}
