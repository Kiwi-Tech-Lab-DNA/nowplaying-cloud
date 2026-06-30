<?php

namespace App\Http\Controllers;

use App\Recognition\AlbumLibrary;
use App\Recognition\CloudinaryUrlBuilder;
use App\Models\Track;
use App\Recognition\TracklistParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /album/{id} — the tap-a-cover detail page (design §3.3). `{id}` is a
 * track's `apple_id`; the server resolves its album, serves the fleet-cached
 * tracklist, and flags which tracks **this** device has heard (from its recent
 * ring). Unresolvable / null id → `200 { tracks: [] }` ("Tracklist unavailable").
 */
class AlbumController
{
    public function __construct(
        private readonly AlbumLibrary $albums,
        private readonly TracklistParser $parser,
        private readonly CloudinaryUrlBuilder $covers,
    ) {}

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $device = $request->user();

        // The tapped tile, if it's still on this device's ring: its artist/title
        // feed the album resolve fallback, and its `heard` list drives highlighting.
        $tile = $device->recentPlays()->where('apple_id', $id)->first();

        // The metadata worker already resolved this track's album; reading the
        // cached `collection_id` skips the per-tap iTunes resolve. Fall back to
        // `forTrack` only when the mapping isn't there yet (worker still in flight).
        $collectionId = Track::find($id)?->collection_id;

        $album = $collectionId !== null
            ? $this->albums->forCollection($collectionId)
            : $this->albums->forTrack($id, $tile?->artist, $tile?->title);

        if ($album === null) {
            return response()->json([
                'id' => $id,
                'title' => null,
                'artist' => null,
                'cover_url' => null,
                'tracks' => [],
            ]);
        }

        $heardIdx = array_flip($this->parser->heardIndices($album['tracks'], $tile?->heard ?? []));

        $tracks = [];
        foreach ($album['tracks'] as $i => $t) {
            $tracks[] = [
                'number' => $t['num'] ?? null,
                'title' => $t['title'] ?? null,
                'apple_id' => isset($t['track_id']) ? (string) $t['track_id'] : null,
                'heard' => isset($heardIdx[$i]),
            ];
        }

        return response()->json([
            'id' => $id,
            'title' => $album['title'],
            'artist' => $album['artist'],
            'cover_url' => $this->covers->build($album['cover_source_url'], CloudinaryUrlBuilder::CARD),
            'tracks' => $tracks,
        ]);
    }
}
