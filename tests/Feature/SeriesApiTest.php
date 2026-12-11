<?php

namespace Tests\Feature;

use App\Models\Season;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeriesApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_can_create_list_show_update_and_delete_series_with_seasons(): void
    {
        $tag = Tag::create(['name' => 'Drama']);

        $createResponse = $this->postJson('/api/v1/series', [
            'title' => 'Breaking Bad',
            'director' => 'Vince Gilligan',
            'genre' => 'Drama',
            'synopsis' => 'Um professor de química vira produtor de metanfetamina.',
            'status' => 'watching',
            'tag_ids' => [$tag->id],
            'seasons' => [
                [
                    'season_number' => 1,
                    'title' => 'Temporada 1',
                    'episodes_count' => 7,
                    'release_year' => 2008,
                ],
                [
                    'season_number' => 2,
                    'episodes_count' => 13,
                    'release_year' => 2009,
                ],
            ],
        ]);

        $createResponse->assertStatus(201);
        $seriesId = $createResponse->json('data.id');
        $this->assertEquals(2, $createResponse->json('data.seasons_count'));
        $this->assertEquals(20, $createResponse->json('data.total_episodes'));
        $this->assertEquals('Vince Gilligan', $createResponse->json('data.director'));

        // List with filter
        $listResponse = $this->getJson('/api/v1/series?status=watching&q=Gilligan');
        $listResponse->assertStatus(200);
        $listResponse->assertJsonCount(1, 'data');

        // Show
        $showResponse = $this->getJson("/api/v1/series/{$seriesId}");
        $showResponse->assertStatus(200);
        $showResponse->assertJsonCount(2, 'data.seasons');

        // Update
        $updateResponse = $this->putJson("/api/v1/series/{$seriesId}", [
            'title' => 'Breaking Bad (Rewatch)',
            'director' => 'Vince Gilligan',
        ]);
        $updateResponse->assertStatus(200);
        $this->assertEquals('Breaking Bad (Rewatch)', $updateResponse->json('data.title'));

        // Delete
        $deleteResponse = $this->deleteJson("/api/v1/series/{$seriesId}");
        $deleteResponse->assertStatus(200);
        $this->assertSoftDeleted('series', ['id' => $seriesId]);
    }

    public function test_can_create_update_and_delete_season_exclusively_under_series(): void
    {
        $seriesA = Series::create(['title' => 'Dark', 'director' => 'Baran bo Odar', 'status' => 'want_to_watch']);
        $seriesB = Series::create(['title' => '1899', 'director' => 'Baran bo Odar', 'status' => 'want_to_watch']);

        // Create season 1 under seriesA
        $storeRes = $this->postJson("/api/v1/series/{$seriesA->id}/seasons", [
            'season_number' => 1,
            'title' => 'Ciclo 1',
            'episodes_count' => 10,
            'release_year' => 2017,
        ]);

        $storeRes->assertStatus(201);
        $seasonId = $storeRes->json('data.id');
        $this->assertEquals($seriesA->id, $storeRes->json('data.series_id'));
        $this->assertEquals(10, $storeRes->json('data.episodes_count'));
        $this->assertEquals(2017, $storeRes->json('data.release_year'));

        // Duplicate season_number in same series fails
        $dupRes = $this->postJson("/api/v1/series/{$seriesA->id}/seasons", [
            'season_number' => 1,
            'episodes_count' => 8,
            'release_year' => 2019,
        ]);
        $dupRes->assertStatus(422);

        // Same season_number in another series succeeds (1:N)
        $otherRes = $this->postJson("/api/v1/series/{$seriesB->id}/seasons", [
            'season_number' => 1,
            'episodes_count' => 8,
            'release_year' => 2022,
        ]);
        $otherRes->assertStatus(201);

        // Cannot update seasonA through seriesB route
        $wrongSeriesRes = $this->putJson("/api/v1/series/{$seriesB->id}/seasons/{$seasonId}", [
            'episodes_count' => 12,
        ]);
        $wrongSeriesRes->assertStatus(404);

        // Update through seriesA succeeds
        $updateRes = $this->putJson("/api/v1/series/{$seriesA->id}/seasons/{$seasonId}", [
            'episodes_count' => 12,
            'release_year' => 2018,
        ]);
        $updateRes->assertStatus(200);
        $this->assertEquals(12, $updateRes->json('data.episodes_count'));
        $this->assertEquals(2018, $updateRes->json('data.release_year'));

        // Delete season
        $this->deleteJson("/api/v1/series/{$seriesA->id}/seasons/{$seasonId}")->assertStatus(200);
        $this->assertSoftDeleted('seasons', ['id' => $seasonId]);
    }

    public function test_can_upload_get_and_delete_series_poster(): void
    {
        config(['filesystems.default' => 'local']);
        Storage::fake('local');

        $series = Series::create(['title' => 'Severance', 'director' => 'Ben Stiller', 'status' => 'watching']);
        $file = UploadedFile::fake()->image('poster.jpg');

        $uploadRes = $this->postJson("/api/v1/series/{$series->id}/poster", ['poster' => $file]);
        $uploadRes->assertStatus(200);
        $this->assertNotNull($series->fresh()->poster_path);

        $getRes = $this->get("/api/v1/series/{$series->id}/poster");
        $getRes->assertStatus(200);

        $delRes = $this->deleteJson("/api/v1/series/{$series->id}/poster");
        $delRes->assertStatus(200);
        $this->assertNull($series->fresh()->poster_path);
    }
}
