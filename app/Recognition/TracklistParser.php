<?php

namespace App\Recognition;

/**
 * Pure helpers for the album-detail page (`/album/{id}`): parse an iTunes lookup
 * response into an ordered tracklist, find the heard track(s), and window a long
 * list. A field-for-field port of `../nowplaying/np_album.py`; oracle:
 * `../nowplaying/test_np_album.py`.
 *
 * Dependency-free like the appliance module (no IO) — the HTTP that fetches the
 * JSON lives in ItunesClient. Track rows keep the oracle shape
 * `['num','disc','title','millis','track_id']`; the controller reshapes them to
 * the API's `{number, title, apple_id, heard}`.
 */
class TracklistParser
{
    /**
     * An iTunes collection lookup → ordered list of track rows, [] if none.
     *
     * Keeps only `wrapperType === 'track'` results and sorts by (disc, track
     * number) so multi-disc albums come out in play order regardless of the API's
     * ordering. Missing numbers sort as 0/1 and never raise.
     *
     * @return list<array{num:?int,disc:?int,title:?string,millis:?int,track_id:mixed}>
     */
    public function parseTracklist(?array $lookupJson): array
    {
        $results = ($lookupJson['results'] ?? null);
        $results = is_array($results) ? $results : [];

        $tracks = [];
        foreach ($results as $r) {
            if (! is_array($r) || ($r['wrapperType'] ?? null) !== 'track') {
                continue;
            }
            $tracks[] = [
                'num' => $r['trackNumber'] ?? null,
                'disc' => $r['discNumber'] ?? null,
                'title' => $r['trackName'] ?? null,
                'millis' => $r['trackTimeMillis'] ?? null,
                'track_id' => $r['trackId'] ?? null,
            ];
        }

        usort($tracks, function ($a, $b) {
            return [($a['disc'] ?? 1), ($a['num'] ?? 0)] <=> [($b['disc'] ?? 1), ($b['num'] ?? 0)];
        });

        return $tracks;
    }

    /**
     * `collectionId` of the first result (a song or collection lookup both carry
     * it), or null. Used to resolve a single song → its album before fetching the
     * full tracklist.
     */
    public function collectionId(?array $lookupJson): mixed
    {
        $results = ($lookupJson['results'] ?? null);
        $results = is_array($results) ? $results : [];

        if ($results === []) {
            return null;
        }

        return $results[0]['collectionId'] ?? null;
    }

    /**
     * Index of the heard track in $tracks, or null.
     *
     * Prefer an exact trackId match (Shazam apple_id == iTunes trackId) so a
     * 'feat.' suffix or punctuation mismatch can't miss; otherwise a
     * normalized-title match, exact first then prefix-either-way (Shazam often
     * drops the '(feat. …)' iTunes keeps).
     */
    public function heardIndex(array $tracks, ?string $heardTitle, mixed $heardTrackId = null): ?int
    {
        if ($heardTrackId !== null) {
            $hid = (string) $heardTrackId;
            foreach ($tracks as $i => $t) {
                if (($t['track_id'] ?? null) !== null && (string) $t['track_id'] === $hid) {
                    return $i;
                }
            }
        }

        $want = $this->normTitle($heardTitle);
        if ($want === '') {
            return null;
        }
        foreach ($tracks as $i => $t) {           // exact normalized match wins
            if ($this->normTitle($t['title'] ?? null) === $want) {
                return $i;
            }
        }
        foreach ($tracks as $i => $t) {           // then either-way prefix (feat. etc.)
            $got = $this->normTitle($t['title'] ?? null);
            if ($got !== '' && (str_starts_with($got, $want) || str_starts_with($want, $got))) {
                return $i;
            }
        }

        return null;
    }

    /**
     * The indices in $tracks of every track the listener has heard off this album,
     * sorted ascending and de-duped. $heard is a list of identity dicts shaped
     * `{'apple_id','title'}`; each is matched through heardIndex (track_id first,
     * then title). Empty/null $heard → [].
     *
     * @return list<int>
     */
    public function heardIndices(array $tracks, ?array $heard): array
    {
        $out = [];
        foreach ($heard ?? [] as $h) {
            $h = is_array($h) ? $h : [];
            $i = $this->heardIndex($tracks, $h['title'] ?? null, $h['apple_id'] ?? null);
            if ($i !== null) {
                $out[$i] = true;
            }
        }
        $indices = array_keys($out);
        sort($indices);

        return $indices;
    }

    /**
     * Pick the visible slice of a tracklist that fits $maxRows rows.
     *
     * Returns `[start, end, moreAfter]`: the half-open row range to draw and the
     * count of tracks hidden *after* it. When the whole list fits, that's the whole
     * list and moreAfter == 0. When it doesn't, the window slides down only as far
     * as needed to keep the heard track visible (on the last row).
     *
     * @return array{0:int,1:int,2:int}
     */
    public function tracklistWindow(int $nTracks, ?int $heardIdx, int $maxRows): array
    {
        if ($maxRows <= 0 || $nTracks <= 0) {
            return [0, 0, 0];
        }
        if ($nTracks <= $maxRows) {
            return [0, $nTracks, 0];
        }
        $start = 0;
        if ($heardIdx !== null && $heardIdx >= $maxRows) {
            $start = min($heardIdx - $maxRows + 1, $nTracks - $maxRows);
            $start = max(0, $start);
        }
        $end = $start + $maxRows;

        return [$start, $end, $nTracks - $end];
    }

    /**
     * Lowercase, keep only alphanumerics — so 'Get Lucky' matches 'Get Lucky
     * (feat. Pharrell Williams)' as a prefix and punctuation/spacing differences
     * between Shazam and iTunes titles don't block a match.
     */
    private function normTitle(?string $text): string
    {
        $lower = mb_strtolower((string) $text);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $lower) ?? '';
    }
}
