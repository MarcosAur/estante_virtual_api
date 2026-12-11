<?php

namespace Tests\Feature;

use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeriesReviewApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Series $series;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);

        $this->series = Series::create([
            'title' => 'Succession',
            'director' => 'Jesse Armstrong',
            'status' => 'watched',
        ]);
    }

    public function test_can_create_update_show_list_and_delete_series_review_with_optional_body(): void
    {
        // Create with rating only (optional body)
        $createRes = $this->postJson("/api/v1/series/{$this->series->id}/review", [
            'rating' => 4.5,
        ]);

        $createRes->assertStatus(201);
        $this->assertEquals(4.5, $createRes->json('data.rating'));
        $this->assertNull($createRes->json('data.body'));

        // Update with title, body and spoiler
        $updateRes = $this->putJson("/api/v1/series/{$this->series->id}/review", [
            'rating' => 5.0,
            'title' => 'Obra-prima',
            'body' => 'Roteiro impecável do início ao fim.',
            'has_spoiler' => true,
        ]);

        $updateRes->assertStatus(200);
        $this->assertEquals(5.0, $updateRes->json('data.rating'));
        $this->assertTrue($updateRes->json('data.has_spoiler'));

        // Show
        $this->getJson("/api/v1/series/{$this->series->id}/review")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Obra-prima');

        // Global listing
        $this->getJson('/api/v1/series-reviews')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Delete
        $this->deleteJson("/api/v1/series/{$this->series->id}/review")->assertStatus(200);
        $this->getJson("/api/v1/series/{$this->series->id}/review")->assertStatus(404);
    }
}
