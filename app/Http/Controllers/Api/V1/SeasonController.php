<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SeasonProgressRequest;
use App\Http\Requests\SeasonStoreRequest;
use App\Http\Requests\SeasonUpdateRequest;
use App\Http\Resources\SeasonResource;
use App\Models\Season;
use App\Models\Series;
use Illuminate\Http\JsonResponse;

class SeasonController extends Controller
{
    public function store(SeasonStoreRequest $request, Series $series): JsonResponse
    {
        $season = $series->seasons()->create([
            'season_number' => $request->season_number,
            'title' => $request->title,
            'episodes_count' => $request->episodes_count,
            'release_year' => $request->release_year,
            'current_episode' => 0,
            'status' => 'want_to_watch',
        ]);

        $this->syncSeriesStatus($series);

        return (new SeasonResource($season->load(['review', 'episodeLogs'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(SeasonUpdateRequest $request, Series $series, Season $season): SeasonResource
    {
        $this->ensureSeasonBelongsToSeries($series, $season);

        $data = $request->validated();
        $season->update($data);

        if ($season->episodes_count > 0 && $season->current_episode >= $season->episodes_count) {
            $season->update([
                'current_episode' => $season->episodes_count,
                'status' => 'watched',
                'finished_at' => $season->finished_at ?: now()->toDateString(),
            ]);
            $this->syncSeriesStatus($series);
        }

        return new SeasonResource($season->fresh(['review', 'episodeLogs']));
    }

    public function destroy(Series $series, Season $season): JsonResponse
    {
        $this->ensureSeasonBelongsToSeries($series, $season);

        $season->delete();
        $this->syncSeriesStatus($series);

        return response()->json(['message' => 'Temporada removida com sucesso.']);
    }

    public function updateProgress(SeasonProgressRequest $request, Series $series, Season $season): SeasonResource
    {
        $this->ensureSeasonBelongsToSeries($series, $season);

        $previousEpisode = (int) $season->current_episode;
        $currentEpisode = (int) $request->current_episode;

        if ($season->episodes_count > 0 && $currentEpisode > $season->episodes_count) {
            abort(422, 'O episódio atual não pode ser superior ao total de episódios da temporada.');
        }

        $status = $request->status ?: $season->status;
        $finishedAt = $request->finished_at ?: $season->finished_at;

        if ($season->episodes_count > 0 && $currentEpisode >= $season->episodes_count) {
            $status = 'watched';
            if (! $finishedAt) {
                $finishedAt = now()->toDateString();
            }
        } elseif ($currentEpisode > 0 && $status === 'want_to_watch') {
            $status = 'watching';
        }

        if ($status === 'watching' && ! $season->started_at) {
            $season->started_at = now()->toDateString();
        }

        $season->update([
            'current_episode' => $currentEpisode,
            'status' => $status,
            'finished_at' => $finishedAt,
            'started_at' => $season->started_at,
        ]);

        if ($currentEpisode !== $previousEpisode || $season->episodeLogs()->count() === 0) {
            $season->episodeLogs()->create([
                'user_id' => $season->user_id,
                'series_id' => $series->id,
                'previous_episode' => $previousEpisode,
                'current_episode' => $currentEpisode,
                'episodes_watched' => max(0, $currentEpisode - $previousEpisode),
                'logged_at' => $request->logged_at ?: now()->toDateString(),
            ]);
        }

        $this->syncSeriesStatus($series);

        return new SeasonResource($season->fresh(['review', 'episodeLogs']));
    }

    private function ensureSeasonBelongsToSeries(Series $series, Season $season): void
    {
        if ($season->series_id !== $series->id) {
            abort(404, 'Temporada não encontrada nesta série.');
        }
    }

    private function syncSeriesStatus(Series $series): void
    {
        $seasons = $series->seasons()->get();

        if ($seasons->isEmpty()) {
            return;
        }

        $allWatched = $seasons->every(fn (Season $s) => $s->status === 'watched');
        $anyActive = $seasons->contains(fn (Season $s) => in_array($s->status, ['watching', 'watched'], true) || $s->current_episode > 0);

        if ($allWatched) {
            $series->update([
                'status' => 'watched',
                'started_at' => $series->started_at ?: now()->toDateString(),
                'finished_at' => $series->finished_at ?: now()->toDateString(),
            ]);
        } elseif ($anyActive) {
            $series->update([
                'status' => 'watching',
                'started_at' => $series->started_at ?: now()->toDateString(),
                'finished_at' => null,
            ]);
        }
    }
}
