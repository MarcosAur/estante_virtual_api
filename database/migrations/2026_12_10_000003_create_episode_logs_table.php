<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('episode_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('series_id')->constrained('series')->cascadeOnDelete();
            $table->foreignUlid('season_id')->constrained('seasons')->cascadeOnDelete();
            $table->unsignedInteger('previous_episode')->default(0);
            $table->unsignedInteger('current_episode');
            $table->unsignedInteger('episodes_watched')->default(0);
            $table->date('logged_at');
            $table->timestamps();

            $table->index(['season_id', 'logged_at'], 'episode_logs_season_logged_idx');
            $table->index(['series_id', 'logged_at'], 'episode_logs_series_logged_idx');
            $table->index(['user_id', 'series_id'], 'episode_logs_user_series_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('episode_logs');
    }
};
