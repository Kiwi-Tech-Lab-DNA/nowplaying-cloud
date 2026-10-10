<?php

namespace App\Http\Controllers;

use App\Jobs\FetchTrackMetadata;
use App\Models\Device;
use App\Models\DeviceEvent;
use App\Models\Track;
use App\Recognition\RecentPlaysStore;
use App\Recognition\RecognitionParser;
use App\Recognition\SongrecClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /ingest — Board 1 uploads one RMS-gated mic WAV window (design doc §3.1).
 * Recognizes inline, updates this device's state, returns a minimal ack. The
 * metadata queue and recent[] ring land in later slices.
 */
class IngestController
{
    public function __construct(
        private readonly SongrecClient $songrec,
        private readonly RecognitionParser $parser,
        private readonly RecentPlaysStore $recentPlays,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:wav'],
        ]);

        $device = $request->user();

        // Re-recognition throttle (design §3.1): once a track is matched we trust
        // it keeps playing for its full length — skip songrec entirely until that
        // length passes, instead of re-recognizing the same song every few seconds.
        // Falls through to a fresh recognition on a manual re-check (`recheck=1`,
        // sent by Board 1's button) or once the track has run its length. A silent
        // room sends no uploads at all (Board 1 RMS-gates), so silence needs nothing.
        if (! $request->boolean('recheck') && ($playing = $this->stillPlaying($device)) !== null) {
            $device->forceFill([
                'current_track' => $playing,   // offset marched to now → position stays continuous
                'last_ingest_at' => now(),     // keep fresh, else state folds to idle mid-song
            ])->save();

            return $this->matchedAck($playing['track_id'] ?? null, $playing['title'] ?? null, $playing['artist'] ?? null);
        }

        // Time the recognize hop — it's the appliance's biggest tunable latency.
        $t0 = microtime(true);
        $track = $this->parser->parse(
            $this->songrec->recognize($request->file('file')->get())
        );
        $recognizeMs = (int) round((microtime(true) - $t0) * 1000);

        if ($track === null || ! $track->matched()) {
            // A miss: the room had sound (Board 1 gated it) but nothing recognized.
            $device->forceFill([
                'miss_count' => $device->miss_count + 1,
                'last_ingest_at' => now(),
            ])->save();

            DeviceEvent::record($device->id, 'ingest.miss', [
                'ok' => false,
                'latency_ms' => $recognizeMs,
                'detail' => ['miss_count' => $device->miss_count],
            ]);

            return response()->json([
                'matched' => false,
                'track_id' => null,
                'title' => null,
                'artist' => null,
            ]);
        }

        $device->forceFill([
            'current_track' => $track->toArray(),
            'miss_count' => 0,
            'last_ingest_at' => now(),
        ])->save();

        DeviceEvent::record($device->id, 'ingest.match', [
            'ok' => true,
            'latency_ms' => $recognizeMs,
            'track_id' => $track->trackId(),
            'title' => $track->title,
            'artist' => $track->artist,
            'detail' => ['album' => $track->album, 'offset' => $track->offset],
        ]);

        // Remember the album on the device's idle mosaic ring (slice 03).
        $this->recentPlays->record($device, $track);

        // Resolve duration / tracklist / lyrics off the request path (design §5).
        // Dedupe: Board 1 re-ingests every few seconds, so a single song would re-dispatch
        // this ~2s job dozens of times and flood the worker. The job stamps `fetched_at` once
        // enriched (keyed by track_id) — so only dispatch for a track we haven't resolved yet.
        $alreadyResolved = Track::where('apple_id', $track->trackId())
            ->whereNotNull('fetched_at')
            ->exists();
        if (! $alreadyResolved) {
            FetchTrackMetadata::dispatch(
                deviceId: $device->id,
                trackId: $track->trackId(),
                appleId: $track->appleId,
                artist: $track->artist,
                title: $track->title,
                album: $track->album,
            );
        }

        return $this->matchedAck($track->trackId(), $track->title, $track->artist);
    }

    /**
     * If the device's current track is still within its length, return it with
     * `offset` marched forward to now (keeps the displayed position continuous
     * across a skipped recognition). Null ⇒ recognize: no current track, unknown
     * length (self-corrects once the worker resolves duration), or length elapsed.
     */
    private function stillPlaying(Device $device): ?array
    {
        $track = $device->current_track;
        // idle (STOP, or a run of misses) → nothing is "still playing"; recognize the next upload
        if ($track === null || $device->last_ingest_at === null || $device->miss_count >= (int) config('nowplaying.idle_after')) {
            return null;
        }

        $duration = Track::find($track['track_id'] ?? null)?->duration_s;
        if ($duration === null) {
            return null;
        }

        $elapsed = (float) $device->last_ingest_at->diffInSeconds(now(), absolute: true);
        $position = (float) ($track['offset'] ?? 0) + $elapsed;
        if ($position >= $duration) {
            return null;
        }

        $track['offset'] = $position;

        return $track;
    }

    private function matchedAck(?string $trackId, ?string $title, ?string $artist): JsonResponse
    {
        return response()->json([
            'matched' => true,
            'track_id' => $trackId,
            'title' => $title,
            'artist' => $artist,
        ]);
    }
}
