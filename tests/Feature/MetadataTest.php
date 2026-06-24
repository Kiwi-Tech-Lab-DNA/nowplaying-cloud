<?php

use App\Jobs\FetchTrackMetadata;
use App\Models\Album;
use App\Models\Track;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;

function recognized(): array
{
    return json_decode(file_get_contents(base_path('tests/fixtures/recognized.json')), true);
}

beforeEach(function () {
    Config::set('nowplaying.cloudinary.cloud_name', 'kiwi');
});

it('dispatches the metadata job to the database queue on a match', function () {
    Queue::fake();
    [, $headers] = deviceWithToken();
    fakeSongrec(recognized());

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    Queue::assertPushed(FetchTrackMetadata::class, function ($job) {
        return $job->trackId === '697194953'
            && $job->artist === 'Daft Punk'
            && $job->queue === 'database';
    });
});

it('does not dispatch the metadata job on a miss', function () {
    Queue::fake();
    [, $headers] = deviceWithToken();
    fakeSongrec(null);

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    Queue::assertNothingPushed();
});

it('worker fills the tracks + albums caches, surfaced by nowplaying', function () {
    [, $headers] = deviceWithToken();
    fakeSongrec(recognized());
    fakeItunes()->duration = 248;
    fakeItunes()->collectionId = '1440857781';
    fakeItunes()->album = [
        'collection_id' => '1440857781', 'title' => 'Random Access Memories',
        'artist' => 'Daft Punk', 'cover_source_url' => 'https://example/art.jpg',
        'tracks' => [['num' => 1, 'disc' => 1, 'title' => 'Get Lucky', 'millis' => 248000, 'track_id' => 697194953]],
    ];
    fakeLyrics()->result = ['lyrics' => '[00:12.30]Like the legend of the phoenix', 'source' => 'netease_yrc'];

    // sync queue runs the job inline during ingest.
    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    // Caches written…
    expect(Track::find('697194953')->duration_s)->toBe(248)
        ->and(Track::find('697194953')->lyrics_source)->toBe('netease_yrc')
        ->and(Album::find('1440857781')->title)->toBe('Random Access Memories');

    // …and surfaced on the read path.
    $body = $this->getJson('/api/nowplaying', $headers)->assertOk()->json();
    expect($body['duration_s'])->toBe(248)
        ->and($body['lyrics_available'])->toBeTrue()
        ->and($body['position_s'])->toBeLessThanOrEqual(248); // capped at duration
});

it('leaves duration null and lyrics unavailable when the worker finds nothing', function () {
    [, $headers] = deviceWithToken();
    fakeSongrec(recognized());
    // fakes default to null — a total metadata miss.

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    $body = $this->getJson('/api/nowplaying', $headers)->assertOk()->json();
    expect($body['duration_s'])->toBeNull()
        ->and($body['lyrics_available'])->toBeFalse();
});

it('is idempotent — a re-dispatch overwrites the same track row', function () {
    [, $headers] = deviceWithToken();
    fakeSongrec(recognized());
    fakeItunes()->duration = 248;

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();
    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    expect(Track::where('apple_id', '697194953')->count())->toBe(1);
});
