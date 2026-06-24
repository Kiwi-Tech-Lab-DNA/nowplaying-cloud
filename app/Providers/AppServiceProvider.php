<?php

namespace App\Providers;

use App\Recognition\CloudinaryUrlBuilder;
use App\Recognition\HttpLyricsResolver;
use App\Recognition\ItunesClient;
use App\Recognition\ItunesHttpClient;
use App\Recognition\LyricsResolver;
use App\Recognition\ProgressCalculator;
use App\Recognition\SongrecClient;
use App\Recognition\SongrecRecognizer;
use App\Recognition\TracklistParser;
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

        // Metadata IO boundaries (design §5) — tests bind fakes in their place.
        $this->app->singleton(ItunesClient::class, function ($app) {
            return new ItunesHttpClient(
                parser: $app->make(TracklistParser::class),
                progress: $app->make(ProgressCalculator::class),
                timeout: (int) config('nowplaying.itunes_timeout', 4),
            );
        });

        $this->app->singleton(LyricsResolver::class, function () {
            return new HttpLyricsResolver(
                timeout: (int) config('nowplaying.lyrics_timeout', 10),
            );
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
