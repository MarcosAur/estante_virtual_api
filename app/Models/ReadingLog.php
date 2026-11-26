<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReadingLog extends Model
{
    use HasFactory, HasUlids, BelongsToUser;

    protected $fillable = [
        'user_id',
        'book_id',
        'previous_page',
        'current_page',
        'pages_read',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_page' => 'integer',
            'current_page' => 'integer',
            'pages_read' => 'integer',
            'logged_at' => 'date:Y-m-d',
        ];
    }

    public function book()
    {
        return $this->belongsTo(Book::class);
    }
}
