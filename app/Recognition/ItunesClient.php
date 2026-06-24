<?php

namespace App\Recognition;

/**
 * iTunes IO boundary (duration + album tracklist). Implemented by
 * ItunesHttpClient in production; faked in tests so no request path or job
 * shells out to Apple. Every method is best-effort and never raises.
 */
interface ItunesClient
{
    /**
     * Best-effort exact song length in seconds (or null). Exact lookup by
     * `apple_id` first, then an artist+title search fallback; clamped to the
     * plausible band. Ports `recognizer.lookup_duration`.
     */
    public function lookupDuration(?string $appleId, ?string $artist, ?string $title): ?int;

    /**
     * The Apple `collectionId` (album id) for a heard track, or null. Follows a
     * song id to its album, uses a collection id directly, and falls back to an
     * artist+title song search. Ports `recognizer._resolve_collection_id`.
     */
    public function resolveCollectionId(?string $appleId, ?string $artist, ?string $title): mixed;

    /**
     * Fetch + parse an album by `collectionId`, or null on a miss/empty. Returns
     * `['collection_id','title','artist','cover_source_url','tracks']` where
     * `tracks` is the oracle-shaped TracklistParser output. Ports the album-fetch
     * half of `recognizer.lookup_tracklist`.
     *
     * @return array{collection_id:mixed,title:?string,artist:?string,cover_source_url:?string,tracks:list<array>}|null
     */
    public function lookupAlbum(mixed $collectionId): ?array;
}
