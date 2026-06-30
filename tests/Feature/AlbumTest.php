<?php

use App\Models\Album;
use App\Models\Track;
use Illuminate\Support\Facades\Config;

beforeEach(function () {
    Config::set('nowplaying.cloudinary.cloud_name', 'kiwi');
});

/** The oracle-shaped album payload a faked iTunes lookup returns. */
function ramAlbum(): array
{
    return [
        'collection_id' => '1440857781',
        'title' => 'Random Access Memories',
        'artist' => 'Daft Punk',
        'cover_source_url' => 'https://example/art.jpg',
        'tracks' => [
            ['num' => 1, 'disc' => 1, 'title' => 'Give Life Back to Music', 'millis' => 200000, 'track_id' => 1440857782],
            ['num' => 2, 'disc' => 1, 'title' => 'Get Lucky (feat. Pharrell Williams)', 'millis' => 248000, 'track_id' => 1440857789],
            ['num' => 3, 'disc' => 1, 'title' => 'Contact', 'millis' => 300000, 'track_id' => 1440857794],
        ],
    ];
}

/** Seed a recent-ring tile on $device, with $heard the tracks heard off it. */
function seedTile($device, string $appleId, array $heard): void
{
    $device->recentPlays()->create([
        'album_key' => json_encode(['album', 'daft punk', 'random access memories']),
        'title' => 'Get Lucky',
        'artist' => 'Daft Punk',
        'album' => 'Random Access Memories',
        'apple_id' => $appleId,
        'cover_source_url' => 'https://example/art.jpg',
        'heard' => $heard,
        'last_heard_at' => now(),
    ]);
}

it('returns the tracklist with heard flags from this device ring', function () {
    [$device, $headers] = deviceWithToken();
    seedTile($device, '1440857789', [['apple_id' => '1440857789', 'title' => 'Get Lucky']]);
    fakeItunes()->collectionId = '1440857781';
    fakeItunes()->album = ramAlbum();

    $body = $this->getJson('/api/album/1440857789', $headers)->assertOk()->json();

    expect($body['id'])->toBe('1440857789')
        ->and($body['title'])->toBe('Random Access Memories')
        ->and($body['artist'])->toBe('Daft Punk')
        ->and($body['cover_url'])->toContain('res.cloudinary.com/kiwi/image/fetch/')
        ->and($body['tracks'])->toHaveCount(3)
        ->and($body['tracks'][1])->toMatchArray(['number' => 2, 'apple_id' => '1440857789', 'heard' => true])
        ->and($body['tracks'][0]['heard'])->toBeFalse()
        ->and($body['tracks'][2]['heard'])->toBeFalse();
});

it('caches the album fleet-wide so a second device reads it without a refetch', function () {
    [$first, $h1] = deviceWithToken();
    seedTile($first, '1440857789', [['apple_id' => '1440857789', 'title' => 'Get Lucky']]);
    fakeItunes()->collectionId = '1440857781';
    fakeItunes()->album = ramAlbum();

    $this->getJson('/api/album/1440857789', $h1)->assertOk()->assertJsonPath('tracks.1.heard', true);
    expect(Album::count())->toBe(1);

    // Vendor goes dark, but the cache stands; a fresh device has heard nothing.
    // (forgetGuards re-resolves auth from the new token — the guard otherwise
    // caches the first device for the rest of the test.)
    fakeItunes()->album = null;
    $this->app['auth']->forgetGuards();
    [, $h2] = deviceWithToken();

    $body = $this->getJson('/api/album/1440857789', $h2)->assertOk()->json();
    expect($body['tracks'])->toHaveCount(3)
        ->and(collect($body['tracks'])->pluck('heard')->every(fn ($h) => $h === false))->toBeTrue();
});

it('skips the iTunes resolve when the track→album mapping is already cached', function () {
    [$device, $headers] = deviceWithToken();
    seedTile($device, '1440857789', [['apple_id' => '1440857789', 'title' => 'Get Lucky']]);

    // The metadata worker has already resolved + cached this track's album.
    Track::create(['apple_id' => '1440857789', 'collection_id' => '1440857781']);
    $ram = ramAlbum();
    Album::create([
        'collection_id' => '1440857781',
        'title' => $ram['title'],
        'artist' => $ram['artist'],
        'cover_source_url' => $ram['cover_source_url'],
        'payload' => $ram['tracks'],
        'fetched_at' => now(),
    ]);

    $body = $this->getJson('/api/album/1440857789', $headers)->assertOk()->json();

    expect($body['title'])->toBe('Random Access Memories')
        ->and($body['tracks'])->toHaveCount(3)
        ->and(fakeItunes()->resolveCalls)->toBe(0); // pure cache read — no per-tap iTunes call
});

it('returns an empty tracklist when the album is unresolvable', function () {
    [, $headers] = deviceWithToken();
    // fakeItunes()->collectionId defaults to null → unresolvable.

    $this->getJson('/api/album/999999', $headers)
        ->assertOk()
        ->assertJson(['id' => '999999', 'title' => null, 'cover_url' => null, 'tracks' => []]);
});

it('requires authentication', function () {
    $this->getJson('/api/album/1440857789')->assertUnauthorized();
});
