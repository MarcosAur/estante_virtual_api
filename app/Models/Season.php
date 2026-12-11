<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Season extends Model
{
    use HasFactory, SoftDeletes, HasUlids, BelongsToUser;

    /**
     * user_id is deliberately omitted to enforce automatic auth assignment and isolation
     */
    protected $fillable = [
        'series_id',
        'season_number',
        'title',
        'episodes_count',
        'release_year',
        'current_episode',
        'status',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'season_number' => 'integer',
            'episodes_count' => 'integer',
            'release_year' => 'integer',
            'current_episode' => 'integer',
            'started_at' => 'date:Y-m-d',
            'finished_at' => 'date:Y-m-d',
        ];
    }

    public function series()
    {
        return $this->belongsTo(Series::class);
    }

    public function review()
    {
        return $this->hasOne(SeasonReview::class);
    }

    public function episodeLogs()
    {
        return $this->hasMany(EpisodeLog::class)->orderBy('logged_at', 'asc')->orderBy('created_at', 'asc');
    }
}
