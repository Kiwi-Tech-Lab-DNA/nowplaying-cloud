<?php

namespace App\Jobs;

use App\Models\Track;
use App\Recognition\AlbumLibrary;
use App\Recognition\ItunesClient;
use App\Recognition\LyricsResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Off-the-request-path metadata resolution for a just-recognized track
 * (design §5). Dispatched from `/ingest` on each match onto the `database`
 * queue. Resolves duration → tracklist → lyrics, writes the fleet-wide caches,
 * and (via the `tracks` row) lets `/nowplaying` surface `duration_s` +
 * `lyrics_available` and `/lyrics` serve the raw string.
 *
 * Idempotent (updateOrCreate, keyed by the stable `track_id`) and best-effort:
 * each vendor hop is guarded so a flaky lookup never fails the job or the others.
 */
class FetchTrackMetadata implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $trackId,
        public readonly ?string $appleId,
        public readonly ?string $artist,
        public readonly ?string $title,
        public readonly ?string $album = null,
    ) {
        $this->onQueue('database');
    }

    public function handle(ItunesClient $itunes, AlbumLibrary $albums, LyricsResolver $lyrics): void
    {
        $duration = $this->attempt('duration', fn () => $itunes->lookupDuration($this->appleId, $this->artist, $this->title));

        // Pre-warm the fleet-wide album cache (`/album` reads it). The payload is
        // the product; we don't need its return value here.
        $this->attempt('tracklist', fn () => $albums->forTrack($this->appleId, $this->artist, $this->title));

        $lyricsResult = $this->attempt('lyrics', fn () => $lyrics->lookup($this->artist, $this->title, $this->album, $duration));

        Track::updateOrCreate(['apple_id' => $this->trackId], [
            'duration_s' => $duration,
            'lyrics' => $lyricsResult['lyrics'] ?? null,
            'lyrics_source' => $lyricsResult['source'] ?? null,
            'fetched_at' => now(),
        ]);
    }

    /** Run one best-effort step; a thrown vendor error degrades to null, never up. */
    private function attempt(string $step, callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            Log::warning('metadata step failed', ['step' => $step, 'track_id' => $this->trackId, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
