<?php

namespace App\Jobs;

use App\Models\DeviceEvent;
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
        public readonly int $deviceId,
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

        // Pre-warm the fleet-wide album cache (`/album` reads it) and keep the
        // resolved `collectionId` — persisting it lets `/album` taps skip the
        // per-tap iTunes resolve and read `forCollection()` straight from cache.
        $album = $this->attempt('tracklist', fn () => $albums->forTrack($this->appleId, $this->artist, $this->title));

        $lyricsResult = $this->attempt('lyrics', fn () => $lyrics->lookup($this->artist, $this->title, $this->album, $duration));

        Track::updateOrCreate(['apple_id' => $this->trackId], [
            'collection_id' => $album['collection_id'] ?? null,
            'duration_s' => $duration,
            'lyrics' => $lyricsResult['lyrics'] ?? null,
            'lyrics_source' => $lyricsResult['source'] ?? null,
            'fetched_at' => now(),
        ]);
    }

    /**
     * Run one best-effort step; a thrown vendor error degrades to null, never up.
     * Each step is logged as a device event (ok/latency/source) — that telemetry
     * is the point of the board detail view's vendor-latency + hit-rate panels.
     */
    private function attempt(string $step, callable $fn): mixed
    {
        $t0 = microtime(true);
        $detail = [];

        try {
            $result = $fn();

            // Hit/miss: a null return is a clean miss. The lyrics step always returns
            // an array, so judge it by whether it actually carries lyrics, and capture
            // which source served them.
            $ok = $result !== null;
            if (is_array($result) && array_key_exists('lyrics', $result)) {
                $ok = ($result['lyrics'] ?? null) !== null;
                $detail['source'] = $result['source'] ?? null;
            }

            $this->event($step, $ok, $t0, $detail);

            return $result;
        } catch (\Throwable $e) {
            Log::warning('metadata step failed', ['step' => $step, 'track_id' => $this->trackId, 'error' => $e->getMessage()]);
            $this->event($step, false, $t0, ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function event(string $step, bool $ok, float $startedAt, array $detail): void
    {
        DeviceEvent::record($this->deviceId, "meta.$step", [
            'ok' => $ok,
            'latency_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'track_id' => $this->trackId,
            'title' => $this->title,
            'artist' => $this->artist,
            'detail' => $detail ?: null,
        ]);
    }
}
