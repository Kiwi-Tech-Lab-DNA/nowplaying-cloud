<?php

use App\Recognition\TracklistParser;

/**
 * A verbatim port of `../nowplaying/test_np_album.py`. Synthesizes a realistic
 * iTunes Lookup response in-process (the same shape the keyless
 * itunes.apple.com lookup returns), so the pure logic is checked without a
 * network call.
 */

/**
 * A collection lookup response: first result is the album, the rest are its
 * tracks (deliberately out of order to prove the sort), each shaped like a real
 * iTunes 'track' result. Track k has trackId collection_id+k.
 */
function itunesLookup(int $n = 13, int $collectionId = 1440857781): array
{
    $results = [[
        'wrapperType' => 'collection',
        'collectionType' => 'Album',
        'collectionId' => $collectionId,
        'collectionName' => 'Random Access Memories',
        'artistName' => 'Daft Punk',
    ]];
    $titles = array_slice([
        'Give Life Back to Music', 'The Game of Love', 'Giorgio by Moroder',
        'Within', 'Instant Crush (feat. Julian Casablancas)', 'Lose Yourself to Dance',
        'Touch (feat. Paul Williams)', 'Get Lucky (feat. Pharrell Williams & Nile Rodgers)',
        'Beyond', 'Motherboard', 'Fragments of Time', "Doin' It Right", 'Contact',
    ], 0, $n);
    $rows = [];
    foreach ($titles as $i => $title) {
        $rows[] = [
            'wrapperType' => 'track',
            'kind' => 'song',
            'trackId' => $collectionId + $i + 1,
            'trackName' => $title,
            'collectionId' => $collectionId,
            'trackNumber' => $i + 1,
            'discNumber' => 1,
            'trackTimeMillis' => 200000 + $i * 1000,
        ];
    }
    $rows = array_reverse($rows);                  // API order is not play order — force a sort

    return ['resultCount' => count($rows) + 1, 'results' => array_merge($results, $rows)];
}

function parser(): TracklistParser
{
    return new TracklistParser;
}

// ---- parse_tracklist ----

it('keeps only tracks in play order', function () {
    $tracks = parser()->parseTracklist(itunesLookup(n: 13));
    expect($tracks)->toHaveCount(13)                              // the collection row is dropped
        ->and(array_column($tracks, 'num'))->toBe(range(1, 13))   // sorted by number
        ->and($tracks[7]['title'])->toStartWith('Get Lucky')
        ->and($tracks[0]['disc'])->toBe(1)
        ->and($tracks[0]['millis'])->toBe(200000);
});

it('orders multidisc by disc then number', function () {
    $j = ['results' => [
        ['wrapperType' => 'track', 'trackName' => 'D2T1', 'discNumber' => 2, 'trackNumber' => 1, 'trackId' => 1],
        ['wrapperType' => 'track', 'trackName' => 'D1T2', 'discNumber' => 1, 'trackNumber' => 2, 'trackId' => 2],
        ['wrapperType' => 'track', 'trackName' => 'D1T1', 'discNumber' => 1, 'trackNumber' => 1, 'trackId' => 3],
    ]];
    expect(array_column(parser()->parseTracklist($j), 'title'))->toBe(['D1T1', 'D1T2', 'D2T1']);
});

it('parses empty and garbage', function () {
    expect(parser()->parseTracklist(null))->toBe([])
        ->and(parser()->parseTracklist([]))->toBe([])
        ->and(parser()->parseTracklist(['results' => []]))->toBe([])
        ->and(parser()->parseTracklist(['results' => [['wrapperType' => 'collection']]]))->toBe([]);
});

it('does not raise on missing numbers', function () {
    $j = ['results' => [['wrapperType' => 'track', 'trackName' => 'X', 'trackId' => 9]]];
    expect(parser()->parseTracklist($j))->toBe([
        ['num' => null, 'disc' => null, 'title' => 'X', 'millis' => null, 'track_id' => 9],
    ]);
});

// ---- collection_id ----

it('reads the collection id', function () {
    expect(parser()->collectionId(itunesLookup(collectionId: 42)))->toBe(42)
        ->and(parser()->collectionId(['results' => []]))->toBeNull()
        ->and(parser()->collectionId(null))->toBeNull();
    // a single-song lookup result still carries the collectionId
    $song = ['results' => [['wrapperType' => 'track', 'collectionId' => 7, 'trackId' => 1]]];
    expect(parser()->collectionId($song))->toBe(7);
});

// ---- heard_index ----

it('matches heard by track id over title', function () {
    $tracks = parser()->parseTracklist(itunesLookup());
    // Get Lucky is track 8 (index 7); its trackId is collection_id+8 = 1440857789
    expect(parser()->heardIndex($tracks, 'literally anything', 1440857789))->toBe(7)
        // id given as a string (Shazam apple_id is a str) still matches
        ->and(parser()->heardIndex($tracks, 'x', '1440857789'))->toBe(7);
});

it('matches heard by title prefix when feat differs', function () {
    $tracks = parser()->parseTracklist(itunesLookup());
    // Shazam hands us the short title; iTunes has the '(feat. …)' suffix
    expect(parser()->heardIndex($tracks, 'Get Lucky'))->toBe(7)
        ->and(parser()->heardIndex($tracks, 'Within'))->toBe(3);
});

it('returns null on no heard match', function () {
    $tracks = parser()->parseTracklist(itunesLookup());
    expect(parser()->heardIndex($tracks, 'Not On This Album'))->toBeNull()
        ->and(parser()->heardIndex($tracks, null))->toBeNull()
        ->and(parser()->heardIndex([], 'Get Lucky'))->toBeNull()
        // a wrong id with no title fallback is a miss, not a false hit
        ->and(parser()->heardIndex($tracks, '', 99999999))->toBeNull();
});

// ---- heard_indices: highlight every heard track, not just one ----

it('collects all heard indices', function () {
    $tracks = parser()->parseTracklist(itunesLookup());     // ids collection+1..13
    $heard = [
        ['apple_id' => 1440857789, 'title' => 'x'],   // Get Lucky -> idx 7 (by id)
        ['apple_id' => null, 'title' => 'Within'],     // by title -> idx 3
        ['apple_id' => 1440857783, 'title' => 'y'],    // The Game of Love -> idx 1
    ];
    expect(parser()->heardIndices($tracks, $heard))->toBe([1, 3, 7]);   // sorted, de-duped
});

it('dedupes and skips misses in heard indices', function () {
    $tracks = parser()->parseTracklist(itunesLookup());
    $heard = [
        ['apple_id' => null, 'title' => 'Get Lucky'],        // idx 7
        ['apple_id' => 1440857789, 'title' => 'Get Lucky'],  // same track -> dup
        ['apple_id' => null, 'title' => 'Not On This Album'], // miss -> skipped
    ];
    expect(parser()->heardIndices($tracks, $heard))->toBe([7]);
});

it('returns empty heard indices for empty input', function () {
    $tracks = parser()->parseTracklist(itunesLookup());
    expect(parser()->heardIndices($tracks, []))->toBe([])
        ->and(parser()->heardIndices($tracks, null))->toBe([]);
});

// ---- tracklist_window ----

it('shows everything when nothing is truncated', function () {
    expect(parser()->tracklistWindow(13, 7, 13))->toBe([0, 13, 0])
        ->and(parser()->tracklistWindow(5, null, 13))->toBe([0, 5, 0]);
});

it('truncates from the top when heard fits', function () {
    // heard near the top fits in the first max_rows rows -> window starts at 0
    [$start, $end, $more] = parser()->tracklistWindow(20, 2, 8);
    expect([$start, $end, $more])->toBe([0, 8, 12])
        ->and($start <= 2 && $end > 2)->toBeTrue();                  // heard visible
});

it('slides to keep heard visible', function () {
    foreach ([10, 15, 19] as $heard) {
        [$start, $end, $more] = parser()->tracklistWindow(20, $heard, 8);
        expect($start <= $heard && $heard < $end)->toBeTrue()       // always visible
            ->and($end - $start)->toBe(8)                            // full window
            ->and($more)->toBe(20 - $end);
    }
});

it('anchors to the bottom when heard is at the end', function () {
    expect(parser()->tracklistWindow(20, 19, 8))->toBe([12, 20, 0]);  // last 8 rows, nothing after
});

it('truncates from the top with no heard', function () {
    expect(parser()->tracklistWindow(20, null, 8))->toBe([0, 8, 12]);
});

it('handles degenerate window inputs', function () {
    expect(parser()->tracklistWindow(0, null, 8))->toBe([0, 0, 0])
        ->and(parser()->tracklistWindow(10, 3, 0))->toBe([0, 0, 0]);
});
