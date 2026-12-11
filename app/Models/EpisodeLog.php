<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EpisodeLog extends Model
{
    use HasFactory, HasUlids, BelongsToUser;

    protected $fillable = [
        'user_id',
        'series_id',
        'season_id',
        'previous_episode',
        'current_episode',
        'episodes_watched',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_episode' => 'integer',
            'current_episode' => 'integer',
            'episodes_watched' => 'integer',
            'logged_at' => 'date:Y-m-d',
        ];
    }

    public function series()
    {
        return $this->belongsTo(Series::class);
    }

    public function season()
    {
        return $this->belongsTo(Season::class);
    }
}
