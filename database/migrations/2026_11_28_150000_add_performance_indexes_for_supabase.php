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
        Schema::table('books', function (Blueprint $table) {
            $table->index(['user_id', 'status'], 'books_user_status_idx');
            $table->index(['user_id', 'created_at'], 'books_user_created_at_idx');
            $table->index(['user_id', 'title'], 'books_user_title_idx');
        });

        Schema::table('movies', function (Blueprint $table) {
            $table->index(['user_id', 'status'], 'movies_user_status_idx');
            $table->index(['user_id', 'created_at'], 'movies_user_created_at_idx');
            $table->index(['user_id', 'title'], 'movies_user_title_idx');
        });

        Schema::table('writing_entries', function (Blueprint $table) {
            $table->index(['user_id', 'kind'], 'writings_user_kind_idx');
            $table->index(['user_id', 'entry_date'], 'writings_user_entry_date_idx');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->index('book_id', 'reviews_book_id_idx');
        });

        Schema::table('movie_reviews', function (Blueprint $table) {
            $table->index('movie_id', 'movie_reviews_movie_id_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex('books_user_status_idx');
            $table->dropIndex('books_user_created_at_idx');
            $table->dropIndex('books_user_title_idx');
        });

        Schema::table('movies', function (Blueprint $table) {
            $table->dropIndex('movies_user_status_idx');
            $table->dropIndex('movies_user_created_at_idx');
            $table->dropIndex('movies_user_title_idx');
        });

        Schema::table('writing_entries', function (Blueprint $table) {
            $table->dropIndex('writings_user_kind_idx');
            $table->dropIndex('writings_user_entry_date_idx');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex('reviews_book_id_idx');
        });

        Schema::table('movie_reviews', function (Blueprint $table) {
            $table->dropIndex('movie_reviews_movie_id_idx');
        });
    }
};
