<?php

use App\Recognition\ItunesHttpClient;
use App\Recognition\ProgressCalculator;
use App\Recognition\TracklistParser;
use Illuminate\Support\Facades\Http;

function itunes(): ItunesHttpClient
{
    return new ItunesHttpClient(new TracklistParser, new ProgressCalculator);
}

it('reuses one lookup call for duration and collectionId of the same track', function () {
    Http::fake(['itunes.apple.com/*' => Http::response([
        'results' => [['wrapperType' => 'track', 'trackTimeMillis' => 248000, 'collectionId' => 123]],
    ])]);

    $c = itunes();
    expect($c->lookupDuration('697194953', 'Daft Punk', 'Get Lucky'))->toBe(248)
        ->and($c->resolveCollectionId('697194953', 'Daft Punk', 'Get Lucky'))->toBe(123);

    Http::assertSentCount(1); // second call served from the in-process memo
});

it('recovers the tracklist via search when the album lookup returns no songs', function () {
    // The lookup endpoint yields only the collection row (the quirk this guards),
    // the search endpoint enumerates the songs — including a stray other-edition row.
    Http::fake([
        'itunes.apple.com/lookup*' => Http::response(['resultCount' => 1, 'results' => [
            ['wrapperType' => 'collection', 'collectionId' => 99, 'collectionName' => 'Renaissance',
                'artistName' => 'Polyphia', 'artworkUrl100' => 'https://x/100x100.jpg'],
        ]]),
        'itunes.apple.com/search*' => Http::response(['results' => [
            ['wrapperType' => 'track', 'collectionId' => 99, 'trackName' => 'Light', 'trackNumber' => 2, 'discNumber' => 1, 'trackTimeMillis' => 210000, 'trackId' => 2],
            ['wrapperType' => 'track', 'collectionId' => 99, 'trackName' => 'Culture Shock', 'trackNumber' => 1, 'discNumber' => 1, 'trackTimeMillis' => 200000, 'trackId' => 1],
            ['wrapperType' => 'track', 'collectionId' => 77, 'trackName' => 'Other Edition', 'trackNumber' => 1, 'discNumber' => 1, 'trackTimeMillis' => 100000, 'trackId' => 3],
        ]]),
    ]);

    $album = itunes()->lookupAlbum(99);

    expect($album)->not->toBeNull()
        ->and($album['title'])->toBe('Renaissance')
        ->and($album['tracks'])->toHaveCount(2)            // collection 77 row filtered out
        ->and($album['tracks'][0]['title'])->toBe('Culture Shock'); // sorted by track number
});

it('does not memoize a failed lookup (stays retryable)', function () {
    Http::fake(['itunes.apple.com/*' => Http::response([], 500)]);

    $c = itunes();
    $c->lookupDuration('1', null, null);
    $c->lookupDuration('1', null, null);

    Http::assertSentCount(2); // empty results were not cached
});
