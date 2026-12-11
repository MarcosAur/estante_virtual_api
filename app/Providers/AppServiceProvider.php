<?php

namespace App\Providers;

use App\Contracts\TemporaryUrlGeneratorInterface;
use App\Helpers\S3TemporaryUrlHelper;
use App\Models\Book;
use App\Models\Movie;
use App\Models\Series;
use App\Services\MediaStorageService;
use App\Services\MediaUrlService;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TemporaryUrlGeneratorInterface::class, function (): S3TemporaryUrlHelper {
            return new S3TemporaryUrlHelper('s3');
        });

        $this->app->singleton(MediaStorageService::class);
        $this->app->singleton(MediaUrlService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'book' => Book::class,
            'movie' => Movie::class,
            'series' => Series::class,
            'user' => \App\Models\User::class,
        ]);
    }
}
