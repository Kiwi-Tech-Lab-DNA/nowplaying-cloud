<?php

namespace App\Http\Controllers;

use App\Models\Track;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /lyrics?track_id=… — Board 1 fetches raw synced lyrics on a track change
 * (design §3.4). The server **never parses** the string (Board 1's `np_lyrics`
 * port does). A missing `tracks` row means the metadata worker is still in
 * flight → `pending:true`; a present row with null lyrics means the track
 * genuinely has none.
 */
class LyricsController
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'track_id' => ['required', 'string'],
        ]);

        $trackId = $validated['track_id'];
        $track = Track::find($trackId);

        return response()->json([
            'track_id' => $trackId,
            'lyrics' => $track?->lyrics,
            'pending' => $track === null,
        ]);
    }
}
