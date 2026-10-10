<?php

use App\Models\Track;

/** Seed a device that is mid-playback of track T1 (duration $duration, $offset in). */
function playing(int $duration = 200, float $offset = 10, ?string $lastIngestAgo = null): array
{
    [$device, $headers] = deviceWithToken();
    Track::create(['apple_id' => 'T1', 'duration_s' => $duration, 'fetched_at' => now()]);
    $device->forceFill([
        'current_track' => ['track_id' => 'T1', 'title' => 'Song', 'artist' => 'Band', 'offset' => $offset],
        'last_ingest_at' => $lastIngestAgo ? now()->sub($lastIngestAgo) : now(),
        'miss_count' => 0,
    ])->save();

    return [$device, $headers];
}

it('skips re-recognition while the track is still within its length', function () {
    [$device, $headers] = playing(duration: 200, offset: 10);
    fakeSongrec(null); // a would-be miss — if songrec ran, matched would be false

    $body = $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk()->json();

    expect($body['matched'])->toBeTrue()           // suppressed: returns the cached match
        ->and($body['track_id'])->toBe('T1')
        ->and($device->fresh()->miss_count)->toBe(0); // no miss recorded — songrec never ran
});

it('marches the offset forward so position stays continuous', function () {
    [$device, $headers] = playing(duration: 200, offset: 10, lastIngestAgo: '20 seconds');
    fakeSongrec(null);

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    // offset was 10, ~20s elapsed → ~30 now.
    expect($device->fresh()->current_track['offset'])->toBeGreaterThanOrEqual(29.0);
});

it('re-recognizes once the track has run its length', function () {
    [, $headers] = playing(duration: 200, offset: 10, lastIngestAgo: '300 seconds'); // 10+300 ≥ 200
    fakeSongrec(null);

    $body = $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk()->json();

    expect($body['matched'])->toBeFalse(); // fell through to recognition → a real miss
});

it('re-recognizes on a manual recheck even within the length', function () {
    [, $headers] = playing(duration: 200, offset: 10);
    fakeSongrec(null);

    $body = $this->postJson('/api/ingest', ['file' => fakeWav(), 'recheck' => 1], $headers)->assertOk()->json();

    expect($body['matched'])->toBeFalse(); // recheck forces recognition
});

it('re-recognizes when the track length is not yet known', function () {
    [$device, $headers] = deviceWithToken();
    $device->forceFill([
        'current_track' => ['track_id' => 'UNKNOWN', 'title' => 'X', 'artist' => 'Y', 'offset' => 5],
        'last_ingest_at' => now(),
    ])->save();
    fakeSongrec(null); // no tracks row → duration unknown → must recognize

    $body = $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk()->json();

    expect($body['matched'])->toBeFalse();
});

it('STOP folds the device to idle and the next upload re-recognizes', function () {
    [$device, $headers] = playing(duration: 200, offset: 10);

    $this->postJson('/api/stop', [], $headers)->assertNoContent();
    expect($this->getJson('/api/nowplaying', $headers)->json('state'))->toBe('idle');

    fakeSongrec(null); // throttle would have returned T1 without running songrec
    $body = $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk()->json();
    expect($body['matched'])->toBeFalse()
        ->and($this->getJson('/api/nowplaying', $headers)->json('state'))->toBe('idle');
});
