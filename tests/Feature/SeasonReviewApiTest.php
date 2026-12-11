<?php

namespace Tests\Feature;

use App\Models\Season;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeasonReviewApiTest extends TestCase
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
            'title' => 'True Detective',
            'director' => 'Nic Pizzolatto',
            'status' => 'watching',
        ]);

        $this->season = $this->series->seasons()->create([
            'season_number' => 1,
            'episodes_count' => 8,
            'release_year' => 2014,
        ]);
    }

    public function test_can_rate_and_review_a_season_independently_from_series(): void
    {
        // Review season
        $seasonRes = $this->postJson("/api/v1/series/{$this->series->id}/seasons/{$this->season->id}/review", [
            'rating' => 5.0,
            'title' => 'Temporada lendária',
            'body' => null,
            'has_spoiler' => false,
        ]);

        $seasonRes->assertStatus(201);
        $this->assertEquals(5.0, $seasonRes->json('data.rating'));

        // Review series with a different rating
        $seriesRes = $this->postJson("/api/v1/series/{$this->series->id}/review", [
            'rating' => 4.0,
            'body' => 'Série irregular entre temporadas, mas ótima no geral.',
        ]);
        $seriesRes->assertStatus(201);

        // Series show includes both series review and season review
        $showRes = $this->getJson("/api/v1/series/{$this->series->id}");
        $showRes->assertStatus(200);
        $this->assertEquals(4.0, $showRes->json('data.review.rating'));
        $this->assertEquals(5.0, $showRes->json('data.seasons.0.review.rating'));
        $this->assertEquals(5.0, $showRes->json('data.seasons_average_rating'));

        // Global season reviews endpoint
        $this->getJson('/api/v1/season-reviews')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.season.series_title', 'True Detective');

        // Wrong series returns 404
        $otherSeries = Series::create(['title' => 'Outra', 'status' => 'want_to_watch']);
        $this->getJson("/api/v1/series/{$otherSeries->id}/seasons/{$this->season->id}/review")
            ->assertStatus(404);

        // Delete season review
        $this->deleteJson("/api/v1/series/{$this->series->id}/seasons/{$this->season->id}/review")
            ->assertStatus(200);
        $this->getJson("/api/v1/series/{$this->series->id}/seasons/{$this->season->id}/review")
            ->assertStatus(404);
    }
}
