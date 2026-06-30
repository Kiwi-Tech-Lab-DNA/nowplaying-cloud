<?php

namespace App\Http\Controllers;

use App\Models\Track;
use App\Recognition\CloudinaryUrlBuilder;
use App\Recognition\ProgressCalculator;
use App\Recognition\RecentPlaysStore;
use App\Recognition\StateDeriver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /nowplaying — Board 2's whole read path (design §3.2). Everything is
 * derived server-side: state (§4), a server-relative position_s, a Cloudinary
 * cover_url, and the recent[] mosaic. The board renders it dumb.
 */
class NowPlayingController
{
    public function __construct(
        private readonly StateDeriver $deriver,
        private readonly ProgressCalculator $progress,
        private readonly RecentPlaysStore $recentPlays,
        private readonly CloudinaryUrlBuilder $covers,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $device = $request->user();
        $now = now();
        $track = $device->current_track;

        $state = $this->deriver->derive(
            currentTrack: $track,
            lastIngestAt: $device->last_ingest_at,
            missCount: $device->miss_count,
            now: $now,
            freshnessTimeout: (int) config('nowplaying.freshness_timeout'),
            idleAfter: (int) config('nowplaying.idle_after'),
        );

        // Base shape — track fields null unless playing (the contract).
        $response = [
            'state' => $state,
            'track_id' => null,
            'title' => null,
            'artist' => null,
            'album' => null,
            'cover_url' => null,
            'duration_s' => null,
            'position_s' => null,
            'lyrics_available' => false,
            'recent' => [],
        ];

        if ($state === StateDeriver::PLAYING) {
            // Duration + lyrics availability come from the fleet-wide `tracks`
            // cache the metadata worker fills (design §5); null/false until it lands.
            $meta = Track::find($track['track_id'] ?? null);
            $duration = $meta?->duration_s !== null ? (float) $meta->duration_s : null;

            // + recognition_lag_s: offset is anchored to the start of the capture window,
            // last_ingest_at to ~one window later — close that fixed gap so position tracks reality.
            $elapsed = (float) $device->last_ingest_at->diffInSeconds($now, absolute: true)
                + (float) config('nowplaying.recognition_lag_s');
            $position = $this->progress->livePosition(
                offset: isset($track['offset']) ? (float) $track['offset'] : 0.0,
                duration: $duration,
                elapsed: $elapsed,
            );

            $response['track_id'] = $track['track_id'] ?? null;
            $response['title'] = $track['title'] ?? null;
            $response['artist'] = $track['artist'] ?? null;
            $response['album'] = $track['album'] ?? null;
            $response['cover_url'] = $this->covers->build($track['cover_source_url'] ?? null, CloudinaryUrlBuilder::CARD);
            $response['duration_s'] = $meta?->duration_s;
            $response['position_s'] = round($position, 1);
            $response['lyrics_available'] = $meta !== null && $meta->lyrics !== null;
        }

        // The mosaic backs idle; on playing it drops the now-playing top tile.
        if ($state !== StateDeriver::SETUP) {
            $nowInfo = $state === StateDeriver::PLAYING ? $track : null;
            $response['recent'] = array_map(fn ($tile) => [
                'id' => $tile->apple_id,
                'cover_url' => $this->covers->build($tile->cover_source_url, CloudinaryUrlBuilder::TILE),
            ], $this->recentPlays->mosaic($device, $nowInfo));
        }

        return response()->json($response);
    }
}
