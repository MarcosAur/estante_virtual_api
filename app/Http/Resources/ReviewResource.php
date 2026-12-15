<?php

namespace App\Http\Resources;

use App\Services\MediaUrlService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'book_id' => $this->book_id,
            'rating' => (float) $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'has_spoiler' => (bool) $this->has_spoiler,
            'is_public' => (bool) $this->is_public,
            'published_at' => $this->published_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'book' => $this->whenLoaded('book', function () {
                return [
                    'id' => $this->book->id,
                    'title' => $this->book->title,
                    'author' => $this->book->author,
                    'cover_path' => $this->book->cover_path,
                    'cover_url' => app(MediaUrlService::class)->resolveDisplayUrl(
                        $this->book->cover_path,
                        "/api/v1/books/{$this->book->id}/cover?v=".$this->book->updated_at?->timestamp
                    ),
                ];
            }),
        ];
    }
}
