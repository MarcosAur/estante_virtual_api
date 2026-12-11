<?php

namespace Tests\Feature;

use App\Models\Season;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeriesEpisodeProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Series $series;
    private Season $season;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);

        $this->series = Series::create([
            'title' => 'The Bear',
            'director' => 'Christopher Storer',
            'status' => 'want_to_watch',
        ]);

        $this->season = $this->series->seasons()->create([
            'season_number' => 1,
            'episodes_count' => 8,
            'release_year' => 2022,
            'current_episode' => 0,
            'status' => 'want_to_watch',
        ]);
    }

    public function test_updating_episode_progress_creates_episode_logs_and_syncs_status(): void
    {
        // Step 1: watch up to episode 3
        $res1 = $this->patchJson("/api/v1/series/{$this->series->id}/seasons/{$this->season->id}/progress", [
            'current_episode' => 3,
            'logged_at' => '2026-12-01',
        ]);

        $res1->assertStatus(200);
        $this->assertEquals(3, $res1->json('data.current_episode'));
        $this->assertEquals(38, $res1->json('data.progress_percentage'));
        $this->assertEquals('watching', $res1->json('data.status'));
        $this->assertCount(1, $res1->json('data.episode_logs'));
        $this->assertEquals(0, $res1->json('data.episode_logs.0.previous_episode'));
        $this->assertEquals(3, $res1->json('data.episode_logs.0.current_episode'));
        $this->assertEquals(3, $res1->json('data.episode_logs.0.episodes_watched'));

        // Series status should automatically become watching
        $this->assertEquals('watching', $this->series->fresh()->status);

        // Step 2: finish season (episode 8 of 8)
        $res2 = $this->patchJson("/api/v1/series/{$this->series->id}/seasons/{$this->season->id}/progress", [
            'current_episode' => 8,
            'logged_at' => '2026-12-05',
        ]);

        $res2->assertStatus(200);
        $this->assertEquals('watched', $res2->json('data.status'));
        $this->assertEquals(100, $res2->json('data.progress_percentage'));
        $this->assertCount(2, $res2->json('data.episode_logs'));
        $this->assertEquals(5, $res2->json('data.episode_logs.1.episodes_watched'));

        // Since all seasons are watched, series status becomes watched
        $this->assertEquals('watched', $this->series->fresh()->status);
        $this->assertNotNull($this->series->fresh()->finished_at);
    }

    public function test_cannot_set_current_episode_higher_than_season_episodes_count(): void
    {
        $res = $this->patchJson("/api/v1/series/{$this->series->id}/seasons/{$this->season->id}/progress", [
            'current_episode' => 9,
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors(['current_episode']);
    }

    public function test_series_stats_include_episodes_watched_this_year(): void
    {
        $this->patchJson("/api/v1/series/{$this->series->id}/seasons/{$this->season->id}/progress", [
            'current_episode' => 8,
            'logged_at' => date('Y') . '-05-10',
        ])->assertStatus(200);

        $stats = $this->getJson('/api/v1/stats');
        $stats->assertStatus(200);
        $stats->assertJsonPath('data.total_series', 1);
        $stats->assertJsonPath('data.series_watched_this_year', 1);
        $stats->assertJsonPath('data.episodes_watched_this_year', 8);
    }
}
