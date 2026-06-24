<?php

namespace App\Recognition;

use App\Models\Album;

/**
 * Fleet-wide album resolver: maps a heard track to its album payload, caching by
 * Apple `collectionId` (design §3.3 / §6). The metadata worker pre-warms the
 * cache; `/album/{id}` reads it. The expensive album fetch only fires on a cache
 * miss — the cheap `collectionId` resolve always does (it's how we find the row).
 *
 * Best-effort throughout: a null return is the page's "Tracklist unavailable".
 */
class AlbumLibrary
{
    public function __construct(private readonly ItunesClient $itunes) {}

    /**
     * The album payload for a heard track, or null. Resolves the track →
     * `collectionId`, then serves it from cache or fetches + stores it.
     *
     * @return array{collection_id:string,title:?string,artist:?string,cover_source_url:?string,tracks:list<array>}|null
     */
    public function forTrack(?string $appleId, ?string $artist, ?string $title): ?array
    {
        $collectionId = $this->itunes->resolveCollectionId($appleId, $artist, $title);
        if ($collectionId === null) {
            return null;
        }

        return $this->forCollection($collectionId);
    }

    /**
     * The album payload for a known `collectionId`, from cache or a fresh fetch
     * (which is then cached fleet-wide).
     *
     * @return array{collection_id:string,title:?string,artist:?string,cover_source_url:?string,tracks:list<array>}|null
     */
    public function forCollection(mixed $collectionId): ?array
    {
        $key = (string) $collectionId;

        $cached = Album::find($key);
        if ($cached !== null) {
            return $this->shape($cached);
        }

        $album = $this->itunes->lookupAlbum($collectionId);
        if ($album === null || ($album['tracks'] ?? []) === []) {
            return null;
        }

        $row = Album::updateOrCreate(['collection_id' => $key], [
            'title' => $album['title'],
            'artist' => $album['artist'],
            'cover_source_url' => $album['cover_source_url'],
            'payload' => $album['tracks'],
            'fetched_at' => now(),
        ]);

        return $this->shape($row);
    }

    /** Reconstruct the album dict from a cached row. */
    private function shape(Album $row): array
    {
        return [
            'collection_id' => $row->collection_id,
            'title' => $row->title,
            'artist' => $row->artist,
            'cover_source_url' => $row->cover_source_url,
            'tracks' => $row->payload ?? [],
        ];
    }
}
