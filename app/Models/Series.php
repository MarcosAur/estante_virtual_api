<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Series extends Model
{
    use HasFactory, SoftDeletes, HasUlids, BelongsToUser;

    protected $table = 'series';

    /**
     * user_id is deliberately omitted to enforce automatic auth assignment and isolation
     */
    protected $fillable = [
        'title',
        'director',
        'genre',
        'synopsis',
        'poster_path',
        'status',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'date:Y-m-d',
            'finished_at' => 'date:Y-m-d',
        ];
    }

    public function seasons()
    {
        return $this->hasMany(Season::class)->orderBy('season_number', 'asc');
    }

    public function review()
    {
        return $this->hasOne(SeriesReview::class);
    }

    public function episodeLogs()
    {
        return $this->hasMany(EpisodeLog::class)->orderBy('logged_at', 'asc')->orderBy('created_at', 'asc');
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'series_tag', 'series_id', 'tag_id')->withTimestamps();
    }
}
