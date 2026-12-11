<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EpisodeLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'series_id' => $this->series_id,
            'season_id' => $this->season_id,
            'previous_episode' => $this->previous_episode,
            'current_episode' => $this->current_episode,
            'episodes_watched' => $this->episodes_watched,
            'logged_at' => $this->logged_at?->format('Y-m-d'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
