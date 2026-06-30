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

it('does not memoize a failed lookup (stays retryable)', function () {
    Http::fake(['itunes.apple.com/*' => Http::response([], 500)]);

    $c = itunes();
    $c->lookupDuration('1', null, null);
    $c->lookupDuration('1', null, null);

    Http::assertSentCount(2); // empty results were not cached
});
