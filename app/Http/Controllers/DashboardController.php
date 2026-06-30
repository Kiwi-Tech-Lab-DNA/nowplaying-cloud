<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Track;
use App\Recognition\CloudinaryUrlBuilder;
use App\Recognition\ProgressCalculator;
use App\Recognition\StateDeriver;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Operator dashboard: live visibility into what the cloud brain is doing across
 * ALL devices (vs `/nowplaying`, which is one per-tenant board read). Read-only;
 * reuses the same derivation (state/position/cover) the board path uses so the
 * dashboard and the boards never disagree. The page polls data() every 2s.
 */
class DashboardController
{
    public function __construct(
        private readonly StateDeriver $deriver,
        private readonly ProgressCalculator $progress,
        private readonly CloudinaryUrlBuilder $covers,
    ) {}

    public function index(): View
    {
        return view('dashboard');
    }

    public function data(): JsonResponse
    {
        $now = now();
        $freshness = (int) config('nowplaying.freshness_timeout');
        $idleAfter = (int) config('nowplaying.idle_after');
        $lag = (float) config('nowplaying.recognition_lag_s');

        $devices = Device::withCount('recentPlays')
            ->orderBy('id')
            ->get()
            ->map(function (Device $d) use ($now, $freshness, $idleAfter, $lag) {
                $track = $d->current_track;
                $state = $this->deriver->derive(
                    currentTrack: $track,
                    lastIngestAt: $d->last_ingest_at,
                    missCount: $d->miss_count,
                    now: $now,
                    freshnessTimeout: $freshness,
                    idleAfter: $idleAfter,
                );

                $meta = $track ? Track::find($track['track_id'] ?? null) : null;

                $position = null;
                $duration = $meta?->duration_s !== null ? (float) $meta->duration_s : null;
                if ($state === StateDeriver::PLAYING && $d->last_ingest_at) {
                    $elapsed = (float) $d->last_ingest_at->diffInSeconds($now, absolute: true) + $lag;
                    $position = round($this->progress->livePosition(
                        offset: isset($track['offset']) ? (float) $track['offset'] : 0.0,
                        duration: $duration,
                        elapsed: $elapsed,
                    ), 1);
                }

                // Recent activity feed: newest few albums this device has heard.
                $recent = $d->recentPlays()
                    ->orderByDesc('last_heard_at')->orderByDesc('id')
                    ->limit(8)->get()
                    ->map(fn ($p) => [
                        'title' => $p->title,
                        'artist' => $p->artist,
                        'heard_ago_s' => $p->last_heard_at ? (int) $p->last_heard_at->diffInSeconds($now, absolute: true) : null,
                        'cover_url' => $this->covers->build($p->cover_source_url, CloudinaryUrlBuilder::TILE),
                    ]);

                return [
                    'id' => $d->id,
                    'name' => $d->name,
                    'state' => $state,
                    'miss_count' => $d->miss_count,
                    'last_ingest_ago_s' => $d->last_ingest_at ? (int) $d->last_ingest_at->diffInSeconds($now, absolute: true) : null,
                    'recent_count' => $d->recent_plays_count,
                    'track' => $track ? [
                        'track_id' => $track['track_id'] ?? null,
                        'title' => $track['title'] ?? null,
                        'artist' => $track['artist'] ?? null,
                        'album' => $track['album'] ?? null,
                        'cover_url' => $this->covers->build($track['cover_source_url'] ?? null, CloudinaryUrlBuilder::CARD),
                    ] : null,
                    'position_s' => $position,
                    'duration_s' => $meta?->duration_s,
                    // Enrichment status of the *current* track (the worker's output).
                    'enrichment' => $track ? [
                        'resolved' => $meta?->fetched_at !== null,
                        'duration' => $meta?->duration_s !== null,
                        'lyrics' => $meta !== null && $meta->lyrics !== null,
                        'fetched_ago_s' => $meta?->fetched_at ? (int) $meta->fetched_at->diffInSeconds($now, absolute: true) : null,
                    ] : null,
                ];
            });

        return response()->json([
            'now' => $now->toIso8601String(),
            'config' => ['freshness_timeout' => $freshness, 'idle_after' => $idleAfter],
            'devices' => $devices,
            'queue' => $this->queueHealth($now),
        ]);
    }

    /**
     * Queue health for the `database` metadata queue. No worker heartbeat exists,
     * so "is the worker alive?" is inferred from the oldest pending job's age:
     * a healthy worker drains jobs in ~seconds, so an old head-of-line job means
     * nothing is processing (the silent-stall the handoff calls out).
     */
    private function queueHealth($now): array
    {
        $pending = DB::table('jobs')->where('queue', 'database');
        $oldestCreated = (clone $pending)->min('created_at'); // unix int, nullable

        return [
            'pending' => $pending->count(),
            'oldest_pending_age_s' => $oldestCreated ? max(0, $now->timestamp - (int) $oldestCreated) : null,
            'failed' => DB::table('failed_jobs')->count(),
        ];
    }
}
