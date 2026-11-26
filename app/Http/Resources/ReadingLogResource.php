<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReadingLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'book_id' => $this->book_id,
            'previous_page' => $this->previous_page,
            'current_page' => $this->current_page,
            'pages_read' => $this->pages_read,
            'logged_at' => $this->logged_at?->format('Y-m-d'),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
