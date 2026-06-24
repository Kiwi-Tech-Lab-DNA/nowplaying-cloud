<?php

use Illuminate\Support\Facades\Config;

function recognizedFixture(): array
{
    return json_decode(file_get_contents(base_path('tests/fixtures/recognized.json')), true);
}

beforeEach(function () {
    // A cloud name so the builder emits res.cloudinary.com URLs in tests.
    Config::set('nowplaying.cloudinary.cloud_name', 'kiwi');
    Config::set('nowplaying.freshness_timeout', 90);
    Config::set('nowplaying.idle_after', 3);
});

it('reports setup for a fresh device', function () {
    [, $headers] = deviceWithToken();

    $this->getJson('/api/nowplaying', $headers)
        ->assertOk()
        ->assertJson(['state' => 'setup', 'track_id' => null, 'recent' => []]);
});

it('reports playing with a cloudinary cover and a position after a match', function () {
    [, $headers] = deviceWithToken();
    fakeSongrec(recognizedFixture());
    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    $body = $this->getJson('/api/nowplaying', $headers)->assertOk()->json();

    expect($body['state'])->toBe('playing')
        ->and($body['track_id'])->toBe('697194953')
        ->and($body['title'])->toBe('Get Lucky')
        ->and($body['artist'])->toBe('Daft Punk')
        ->and($body['album'])->toBe('Random Access Memories')
        ->and($body['cover_url'])->toContain('res.cloudinary.com/kiwi/image/fetch/')
        ->and($body['position_s'])->toBeGreaterThanOrEqual(42.5); // ≈ offset
});

it('advances position_s by the elapsed wall-clock', function () {
    [, $headers] = deviceWithToken();
    fakeSongrec(recognizedFixture());
    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    $first = $this->getJson('/api/nowplaying', $headers)->json('position_s');

    $this->travel(5)->seconds();
    $later = $this->getJson('/api/nowplaying', $headers)->json('position_s');

    expect($later - $first)->toBeGreaterThanOrEqual(4.5)->toBeLessThanOrEqual(6.0);
});

it('flips to idle after a run of misses, with recent populated', function () {
    [, $headers] = deviceWithToken();

    // One match seeds current_track + the recent ring…
    fakeSongrec(recognizedFixture());
    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    // …then IDLE_AFTER misses.
    fakeSongrec(null);
    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();
    }

    $body = $this->getJson('/api/nowplaying', $headers)->assertOk()->json();

    expect($body['state'])->toBe('idle')
        ->and($body['title'])->toBeNull()         // track fields null when idle
        ->and($body['recent'])->toHaveCount(1)
        ->and($body['recent'][0]['id'])->toBe('697194953')
        ->and($body['recent'][0]['cover_url'])->toContain('res.cloudinary.com/kiwi/image/fetch/');
});

it('folds to idle once the freshness timeout passes', function () {
    [, $headers] = deviceWithToken();
    fakeSongrec(recognizedFixture());
    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    $this->travel(91)->seconds(); // > T

    $this->getJson('/api/nowplaying', $headers)
        ->assertOk()
        ->assertJson(['state' => 'idle'])
        ->assertJsonPath('recent.0.id', '697194953');
});
