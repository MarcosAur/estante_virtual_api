<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeasonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $progress = $this->episodes_count > 0
            ? min(100, (int) round(($this->current_episode / $this->episodes_count) * 100))
            : 0;

        return [
            'id' => $this->id,
            'series_id' => $this->series_id,
            'season_number' => $this->season_number,
            'title' => $this->title,
            'episodes_count' => $this->episodes_count,
            'release_year' => $this->release_year,
            'current_episode' => $this->current_episode,
            'progress_percentage' => $progress,
            'status' => $this->status,
            'started_at' => $this->started_at?->format('Y-m-d'),
            'finished_at' => $this->finished_at?->format('Y-m-d'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'review' => new SeasonReviewResource($this->whenLoaded('review')),
            'episode_logs' => EpisodeLogResource::collection($this->whenLoaded('episodeLogs')),
        ];
    }
}
