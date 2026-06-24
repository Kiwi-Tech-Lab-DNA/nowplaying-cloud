<?php

namespace App\Providers;

use App\Recognition\CloudinaryUrlBuilder;
use App\Recognition\SongrecClient;
use App\Recognition\SongrecRecognizer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Recognition IO boundary — tests bind a fake in its place.
        $this->app->singleton(SongrecClient::class, function () {
            return new SongrecRecognizer(
                binary: (string) config('nowplaying.songrec_bin', 'songrec'),
            );
        });

        // The cover-art swap-point (design §7).
        $this->app->singleton(CloudinaryUrlBuilder::class, function () {
            return CloudinaryUrlBuilder::fromConfig(config('nowplaying.cloudinary', []));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
