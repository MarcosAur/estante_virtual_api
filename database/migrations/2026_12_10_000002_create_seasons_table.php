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
        Schema::create('seasons', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('series_id')->constrained('series')->cascadeOnDelete();
            $table->unsignedSmallInteger('season_number')->default(1);
            $table->string('title')->nullable();
            $table->unsignedInteger('episodes_count')->default(0);
            $table->unsignedSmallInteger('release_year')->nullable();
            $table->unsignedInteger('current_episode')->default(0);
            $table->string('status')->default('want_to_watch');
            $table->date('started_at')->nullable();
            $table->date('finished_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['series_id', 'season_number'], 'seasons_series_number_idx');
            $table->index(['series_id', 'status'], 'seasons_series_status_idx');
            $table->index(['user_id', 'series_id'], 'seasons_user_series_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seasons');
    }
};
