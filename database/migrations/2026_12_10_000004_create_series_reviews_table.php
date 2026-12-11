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
        Schema::create('series_reviews', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('series_id')->constrained('series')->cascadeOnDelete();
            $table->decimal('rating', 3, 1)->default(0);
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->boolean('has_spoiler')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'series_id']);
            $table->index(['user_id', 'rating']);
            $table->index('series_id', 'series_reviews_series_id_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('series_reviews');
    }
};
