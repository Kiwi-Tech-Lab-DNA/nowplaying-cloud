<?php

use App\Models\Track;

it('reports pending while the worker is still in flight', function () {
    [, $headers] = deviceWithToken();
    // No tracks row yet → the job hasn't landed.

    $this->getJson('/api/lyrics?track_id=697194953', $headers)
        ->assertOk()
        ->assertExactJson(['track_id' => '697194953', 'lyrics' => null, 'pending' => true]);
});

it('returns the raw lyrics string once cached', function () {
    [, $headers] = deviceWithToken();
    Track::create([
        'apple_id' => '697194953',
        'duration_s' => 248,
        'lyrics' => '[00:12.30]Like the legend of the phoenix',
        'lyrics_source' => 'netease_yrc',
        'fetched_at' => now(),
    ]);

    $this->getJson('/api/lyrics?track_id=697194953', $headers)
        ->assertOk()
        ->assertExactJson([
            'track_id' => '697194953',
            'lyrics' => '[00:12.30]Like the legend of the phoenix',
            'pending' => false,
        ]);
});

it('returns null lyrics (not pending) when the track genuinely has none', function () {
    [, $headers] = deviceWithToken();
    Track::create(['apple_id' => '697194953', 'duration_s' => 248, 'lyrics' => null, 'fetched_at' => now()]);

    $this->getJson('/api/lyrics?track_id=697194953', $headers)
        ->assertOk()
        ->assertExactJson(['track_id' => '697194953', 'lyrics' => null, 'pending' => false]);
});

it('rejects a missing track_id with 422', function () {
    [, $headers] = deviceWithToken();

    $this->getJson('/api/lyrics', $headers)->assertStatus(422);
});

it('requires authentication', function () {
    $this->getJson('/api/lyrics?track_id=697194953')->assertUnauthorized();
});
