<?php

namespace App\Http\Controllers;

use App\Jobs\FetchTrackMetadata;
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

        return response()->json([
            'matched' => true,
            'track_id' => $track->trackId(),
            'title' => $track->title,
            'artist' => $track->artist,
        ]);
    }
}
