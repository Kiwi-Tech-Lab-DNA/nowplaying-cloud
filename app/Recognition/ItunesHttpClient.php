<?php

namespace App\Recognition;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The live iTunes client: keyless `itunes.apple.com` lookup/search over HTTPS.
 * A field-for-field port of `recognizer.lookup_duration` /
 * `_resolve_collection_id` and the album-fetch half of `lookup_tracklist`
 * (the pure parse lives in TracklistParser, the clamp in ProgressCalculator).
 *
 * Best-effort like the appliance: every hop is guarded so a network/JSON/timeout
 * failure degrades to null, never raising onto the queue or a request path.
 */
class ItunesHttpClient implements ItunesClient
{
    private const BASE = 'https://itunes.apple.com/';

    /** Bounded in-process memo of successful lookups (see get()). */
    private array $cache = [];

    private const CACHE_MAX = 64;

    public function __construct(
        private readonly TracklistParser $parser,
        private readonly ProgressCalculator $progress,
        private readonly int $timeout = 4,
    ) {}

    public function lookupDuration(?string $appleId, ?string $artist, ?string $title): ?int
    {
        $ms = null;
        if ($appleId !== null && $appleId !== '') {
            $ms = $this->trackMillis('lookup', ['id' => $appleId]);
        }

        if ($this->progress->clampDuration($ms) === null && ($artist || $title)) {
            $term = trim(($artist ?? '').' '.($title ?? ''));
            $ms = $this->trackMillis('search', ['term' => $term, 'entity' => 'song', 'limit' => 1]);
        }

        return $this->progress->clampDuration($ms);
    }

    public function resolveCollectionId(?string $appleId, ?string $artist, ?string $title): mixed
    {
        if ($appleId !== null && $appleId !== '') {
            $results = $this->get('lookup', ['id' => $appleId])['results'] ?? [];
            if (is_array($results) && $results !== []) {
                $first = $results[0];
                if (($first['wrapperType'] ?? null) === 'collection') {
                    return $first['collectionId'] ?? $appleId;
                }
                if (! empty($first['collectionId'])) {
                    return $first['collectionId'];
                }
            }
        }

        if ($artist || $title) {
            $term = trim(($artist ?? '').' '.($title ?? ''));

            return $this->parser->collectionId(
                $this->get('search', ['term' => $term, 'entity' => 'song', 'limit' => 1])
            );
        }

        return null;
    }

    public function lookupAlbum(mixed $collectionId): ?array
    {
        // `entity=song` is required: a bare collection lookup returns only the
        // album row, not its tracks.
        $json = $this->get('lookup', ['id' => $collectionId, 'entity' => 'song']);
        $tracks = $this->parser->parseTracklist($json);
        $collection = $this->collectionRow($json);

        // Some albums return ONLY the collection row from lookup+entity=song (no
        // song rows at all) while the search endpoint still enumerates them. When
        // that happens, recover the tracks by album name + artist, keeping just the
        // rows on this exact collection (search bleeds in other editions/singles).
        if ($tracks === [] && ($collection['collectionName'] ?? null) !== null) {
            $tracks = $this->searchTracklist($collectionId, $collection['collectionName'], $collection['artistName'] ?? null);
        }

        if ($tracks === []) {
            return null;
        }

        return [
            'collection_id' => $collection['collectionId'] ?? $collectionId,
            'title' => $collection['collectionName'] ?? null,
            'artist' => $collection['artistName'] ?? null,
            'cover_source_url' => $this->albumArt($collection),
            'tracks' => $tracks,
        ];
    }

    /**
     * Tracklist for an album the `lookup` endpoint won't enumerate, via `search`.
     * Filters to the exact `collectionId` (a term search returns other editions
     * and same-named singles too), then reuses the normal tracklist parse + sort.
     */
    private function searchTracklist(mixed $collectionId, string $album, ?string $artist): array
    {
        $term = trim(($artist !== null ? $artist.' ' : '').$album);
        $json = $this->get('search', ['term' => $term, 'entity' => 'song', 'limit' => 200]);

        $json['results'] = array_values(array_filter(
            $json['results'] ?? [],
            fn ($r) => is_array($r) && (string) ($r['collectionId'] ?? '') === (string) $collectionId,
        ));

        return $this->parser->parseTracklist($json);
    }

    /** trackTimeMillis of the first result, or null. Never raises. */
    private function trackMillis(string $path, array $query): ?int
    {
        $results = $this->get($path, $query)['results'] ?? [];
        $ms = is_array($results) && $results !== [] ? ($results[0]['trackTimeMillis'] ?? null) : null;

        return is_int($ms) ? $ms : null;
    }

    /** The first `wrapperType === 'collection'` result (the album header), or []. */
    private function collectionRow(?array $json): array
    {
        foreach (($json['results'] ?? []) as $r) {
            if (is_array($r) && ($r['wrapperType'] ?? null) === 'collection') {
                return $r;
            }
        }

        return [];
    }

    /** A larger album-art source URL from the 100px artwork iTunes returns. */
    private function albumArt(array $collection): ?string
    {
        $url = $collection['artworkUrl100'] ?? $collection['artworkUrl60'] ?? null;
        if (! is_string($url) || $url === '') {
            return null;
        }

        return str_replace(['100x100', '60x60'], '600x600', $url);
    }

    /**
     * One itunes.apple.com query → decoded JSON, or [] on any failure.
     *
     * Memoized per process: duration + collectionId resolution both hit the
     * identical `lookup?id={appleId}` endpoint and parse different fields, so
     * without this every matched track makes that call twice. Only successful
     * (non-empty) responses are cached — a failure must stay retryable, and a
     * cached collection lookup is what lets a 2nd track from a known album skip
     * the network entirely.
     *
     * ponytail: bounded FIFO (CACHE_MAX), not an LRU, and it lives for the whole
     * worker — fine because iTunes catalog rows are immutable for our purposes.
     */
    private function get(string $path, array $query): array
    {
        ksort($query);
        $key = $path.'?'.json_encode($query);

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        try {
            $response = Http::timeout($this->timeout)
                ->withHeaders(['User-Agent' => 'now-playing/1.0'])
                ->get(self::BASE.$path, $query);

            $json = $response->json();
            $result = is_array($json) ? $json : [];
        } catch (\Throwable $e) {            // network / JSON / timeout — all best-effort
            Log::warning('itunes lookup failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }

        if ($result !== []) {
            if (count($this->cache) >= self::CACHE_MAX) {
                array_shift($this->cache); // evict oldest
            }
            $this->cache[$key] = $result;
        }

        return $result;
    }
}
