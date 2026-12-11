<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    use HasFactory, HasUlids, BelongsToUser;

    protected $fillable = [
        'name',
        'color',
    ];

    public function books()
    {
        return $this->belongsToMany(Book::class, 'book_tag', 'tag_id', 'book_id')->withTimestamps();
    }

    public function movies()
    {
        return $this->belongsToMany(Movie::class, 'movie_tag', 'tag_id', 'movie_id')->withTimestamps();
    }

    public function series()
    {
        return $this->belongsToMany(Series::class, 'series_tag', 'tag_id', 'series_id')->withTimestamps();
    }

    public function writingEntries()
    {
        return $this->belongsToMany(WritingEntry::class, 'tag_writing_entry', 'tag_id', 'writing_entry_id')->withTimestamps();
    }
}
