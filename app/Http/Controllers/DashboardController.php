<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\DeviceEvent;
use App\Models\Track;
use App\Recognition\AlbumLibrary;
use App\Recognition\CloudinaryUrlBuilder;
use App\Recognition\LyricsFormatter;
use App\Recognition\ProgressCalculator;
use App\Recognition\StateDeriver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Operator dashboard: live visibility into what the cloud brain is doing across
 * ALL devices (vs `/nowplaying`, which is one per-tenant board read). Read-only;
 * reuses the same derivation (state/position/cover) the board path uses so the
 * dashboard and the boards never disagree. The fleet page polls data() every 2s;
 * the per-board page polls deviceData().
 */
class DashboardController
{
    public function __construct(
        private readonly StateDeriver $deriver,
        private readonly ProgressCalculator $progress,
        private readonly CloudinaryUrlBuilder $covers,
        private readonly LyricsFormatter $lyrics,
        private readonly AlbumLibrary $albums,
    ) {}

    public function index(): View
    {
        return view('dashboard');
    }

    public function data(): JsonResponse
    {
        $now = now();

        $devices = Device::withCount('recentPlays')->orderBy('id')->get()
            ->map(fn (Device $d) => $this->summarize($d, $now));

        return response()->json([
            'now' => $now->toIso8601String(),
            'config' => [
                'freshness_timeout' => (int) config('nowplaying.freshness_timeout'),
                'idle_after' => (int) config('nowplaying.idle_after'),
            ],
            'devices' => $devices,
            'queue' => $this->queueHealth($now),
        ]);
    }

    public function detail(Device $device): View
    {
        return view('dashboard-device', [
            'device' => $device,
            'modes' => $device->modes()->orderBy('slot')->get()->groupBy('segment'),
        ]);
    }

    /**
     * Catalog form: one checkbox (`enabled[seg][slot]`) + one text input (`label[seg][slot]`)
     * per reported mode. Unchecked boxes don't post, so every row is rewritten from the form.
     */
    public function saveCatalog(Device $device): RedirectResponse
    {
        $enabled = (array) request('enabled', []);
        $label = (array) request('label', []);
        foreach ($device->modes as $m) {
            $m->update([
                'enabled' => isset($enabled[$m->segment][$m->slot]),
                'label' => trim((string) ($label[$m->segment][$m->slot] ?? '')) ?: null,
            ]);
        }

        return back();
    }

    /**
     * WLED preset-manager page. Pure shell + the board's stored LAN host — the browser
     * fetches presets/effects and writes the cycle order to WLED directly (CORS *), so
     * there is no cloud→WLED call here (deliberate departure from the polling pages).
     */
    public function presets(Device $device): View
    {
        return view('dashboard-presets', ['device' => $device]);
    }

    public function saveWledHost(Device $device): RedirectResponse
    {
        // Store a bare host (no scheme, no trailing slash) — the browser prepends http://.
        // Strip an entered scheme so we can't end up building http://http://…
        $host = rtrim(preg_replace('#^https?://#i', '', trim((string) request('wled_host'))), '/');
        $device->update(['wled_host' => $host ?: null]);

        return back();
    }

    /**
     * Everything saved for one track — lazy-loaded by the detail view on click:
     * stored metadata (duration/lyrics), plus the fleet-cached album tracklist.
     * The tracklist is a pure cache read off the persisted `collection_id` (no
     * iTunes call); the current track is flagged so the operator can spot it.
     */
    public function trackDetail(Track $track): JsonResponse
    {
        $album = $track->collection_id !== null
            ? $this->albums->forCollection($track->collection_id)
            : null;

        // Which of this album's tracks have we actually heard + saved lyrics for?
        // One query (set lookup), so tracklist rows can be gated on lyrics-viewability.
        $withLyrics = $album
            ? Track::whereIn('apple_id', collect($album['tracks'])->pluck('track_id')->filter()->map(fn ($i) => (string) $i)->all())
                ->whereNotNull('lyrics')->pluck('apple_id')->flip()
            : collect();

        return response()->json([
            'track_id' => $track->apple_id,
            'duration_s' => $track->duration_s,
            'source' => $track->lyrics_source,
            'fetched_ago_s' => $track->fetched_at ? (int) $track->fetched_at->diffInSeconds(now(), absolute: true) : null,
            'album' => $album ? [
                'title' => $album['title'],
                'artist' => $album['artist'],
                'cover_url' => $this->covers->build($album['cover_source_url'], CloudinaryUrlBuilder::CARD),
                'tracks' => collect($album['tracks'])->map(fn ($t) => [
                    'num' => $t['num'] ?? null,
                    'title' => $t['title'] ?? null,
                    'duration_s' => isset($t['millis']) ? intdiv((int) $t['millis'], 1000) : null,
                    'current' => isset($t['track_id']) && (string) $t['track_id'] === $track->apple_id,
                    'track_id' => isset($t['track_id']) ? (string) $t['track_id'] : null,
                    'has_lyrics' => isset($t['track_id']) && $withLyrics->has((string) $t['track_id']),
                ])->all(),
            ] : null,
            'lines' => $track->lyrics !== null ? $this->lyrics->toLines($track->lyrics, $track->lyrics_source) : [],
        ]);
    }

    /** Per-board drill-in: live summary + ingest/vendor aggregates + activity timeline. */
    public function deviceData(Device $device): JsonResponse
    {
        $now = now();
        $device->loadCount('recentPlays');
        $since = $now->copy()->subDay();

        // Aggregates over the last 24h, one grouped pass.
        $agg = DeviceEvent::where('device_id', $device->id)
            ->where('created_at', '>=', $since)
            ->selectRaw('type, count(*) as n, sum(case when ok then 1 else 0 end) as oks, avg(latency_ms) as avg_ms')
            ->groupBy('type')->get()->keyBy('type');

        $stat = fn (string $type) => [
            'n' => (int) ($agg[$type]->n ?? 0),
            'oks' => (int) ($agg[$type]->oks ?? 0),
            'avg_ms' => isset($agg[$type]) && $agg[$type]->avg_ms !== null ? (int) round($agg[$type]->avg_ms) : null,
        ];

        $match = $stat('ingest.match');
        $miss = $stat('ingest.miss');
        $total = $match['n'] + $miss['n'];

        // Recognition latency: window-weighted mean across matches + misses.
        $weighted = ($match['avg_ms'] ?? 0) * $match['n'] + ($miss['avg_ms'] ?? 0) * $miss['n'];

        // Ingest cadence: uploads in the last 10 min / 10. THE knob behind
        // freshness_timeout / idle_after — tune those against the real rate.
        $cadence = DeviceEvent::where('device_id', $device->id)
            ->whereIn('type', ['ingest.match', 'ingest.miss'])
            ->where('created_at', '>=', $now->copy()->subMinutes(10))->count();

        // Lyrics source mix (which resolver actually served), from the cast detail.
        $lyricsSources = DeviceEvent::where('device_id', $device->id)
            ->where('type', 'meta.lyrics')->where('ok', true)
            ->where('created_at', '>=', $since)->get()
            ->groupBy(fn ($e) => $e->detail['source'] ?? 'unknown')
            ->map->count();

        return response()->json([
            'now' => $now->toIso8601String(),
            'device' => $this->summarize($device, $now),
            'ingest' => [
                'matches' => $match['n'],
                'misses' => $miss['n'],
                'total' => $total,
                'match_rate' => $total ? (int) round($match['n'] / $total * 100) : null,
                'avg_recognize_ms' => $total ? (int) round($weighted / $total) : null,
                'cadence_per_min' => round($cadence / 10, 1),
            ],
            'vendors' => [
                'duration' => $stat('meta.duration'),
                'tracklist' => $stat('meta.tracklist'),
                'lyrics' => $stat('meta.lyrics') + ['sources' => $lyricsSources],
            ],
            'albums' => $this->albumsRecognized($device),
            'events' => $this->timeline($device, $now),
        ]);
    }

    /** Albums on the device's ring, left-joined to their lyrics/duration enrichment. */
    private function albumsRecognized(Device $device): array
    {
        $plays = $device->recentPlays()
            ->orderByDesc('last_heard_at')->orderByDesc('id')->limit(50)->get();

        // recent_plays.apple_id == tracks.apple_id when an Apple id exists (the common
        // case); synthetic-keyed plays just show no enrichment.
        $tracks = Track::whereIn('apple_id', $plays->pluck('apple_id')->filter()->all())
            ->get()->keyBy('apple_id');

        return $plays->map(function ($p) use ($tracks) {
            $t = $p->apple_id ? $tracks->get($p->apple_id) : null;

            return [
                'track_id' => $t?->apple_id, // present only when enrichment (and lyrics) exist
                'title' => $p->title,
                'artist' => $p->artist,
                'album' => $p->album,
                'cover_url' => $this->covers->build($p->cover_source_url, CloudinaryUrlBuilder::TILE),
                'heard_count' => is_array($p->heard) ? count($p->heard) : 0,
                'last_heard_at' => $p->last_heard_at?->toIso8601String(),
                'duration_s' => $t?->duration_s,
                'lyrics' => $t !== null && $t->lyrics !== null,
                'lyrics_source' => $t?->lyrics_source,
            ];
        })->all();
    }

    /** Newest activity events for the timeline. */
    private function timeline(Device $device, Carbon $now): array
    {
        return DeviceEvent::where('device_id', $device->id)
            ->orderByDesc('id')->limit(120)->get()
            ->map(fn (DeviceEvent $e) => [
                'type' => $e->type,
                'ok' => $e->ok,
                'latency_ms' => $e->latency_ms,
                'title' => $e->title,
                'artist' => $e->artist,
                'detail' => $e->detail,
                'ago_s' => $e->created_at ? (int) $e->created_at->diffInSeconds($now, absolute: true) : null,
            ])->all();
    }

    /** The shared per-device shape used by both the fleet grid and the detail page. */
    private function summarize(Device $d, Carbon $now): array
    {
        $freshness = (int) config('nowplaying.freshness_timeout');
        $idleAfter = (int) config('nowplaying.idle_after');
        $lag = (float) config('nowplaying.recognition_lag_s');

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
        $duration = $meta?->duration_s !== null ? (float) $meta->duration_s : null;

        $position = null;
        if ($state === StateDeriver::PLAYING && $d->last_ingest_at) {
            $elapsed = (float) $d->last_ingest_at->diffInSeconds($now, absolute: true) + $lag;
            $position = round($this->progress->livePosition(
                offset: isset($track['offset']) ? (float) $track['offset'] : 0.0,
                duration: $duration,
                elapsed: $elapsed,
            ), 1);
        }

        $recent = $d->recentPlays()
            ->orderByDesc('last_heard_at')->orderByDesc('id')->limit(8)->get()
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
            'enrichment' => $track ? [
                'resolved' => $meta?->fetched_at !== null,
                'duration' => $meta?->duration_s !== null,
                'lyrics' => $meta !== null && $meta->lyrics !== null,
                'fetched_ago_s' => $meta?->fetched_at ? (int) $meta->fetched_at->diffInSeconds($now, absolute: true) : null,
            ] : null,
        ];
    }

    /**
     * Queue health for the `database` metadata queue. No worker heartbeat exists,
     * so "is the worker alive?" is inferred from the oldest pending job's age:
     * a healthy worker drains jobs in ~seconds, so an old head-of-line job means
     * nothing is processing (the silent-stall the handoff calls out).
     */
    private function queueHealth(Carbon $now): array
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
