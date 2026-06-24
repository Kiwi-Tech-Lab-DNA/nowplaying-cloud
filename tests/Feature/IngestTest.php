<?php

use Illuminate\Http\UploadedFile;

it('recognizes an upload and stores the current track', function () {
    fakeSongrec(json_decode(file_get_contents(base_path('tests/fixtures/recognized.json')), true));
    [$device, $headers] = deviceWithToken();

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)
        ->assertOk()
        ->assertJson([
            'matched' => true,
            'track_id' => '697194953',
            'title' => 'Get Lucky',
            'artist' => 'Daft Punk',
        ]);

    $device->refresh();
    expect($device->current_track['title'])->toBe('Get Lucky')
        ->and($device->miss_count)->toBe(0)
        ->and($device->last_ingest_at)->not->toBeNull();
});

it('records a miss when nothing recognizes', function () {
    fakeSongrec(null);
    [$device, $headers] = deviceWithToken();

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)
        ->assertOk()
        ->assertJson([
            'matched' => false,
            'track_id' => null,
            'title' => null,
            'artist' => null,
        ]);

    $device->refresh();
    expect($device->miss_count)->toBe(1)
        ->and($device->current_track)->toBeNull()
        ->and($device->last_ingest_at)->not->toBeNull();
});

it('rejects a non-wav upload with 422', function () {
    fakeSongrec(null);
    [, $headers] = deviceWithToken();

    $this->postJson('/api/ingest', [
        'file' => UploadedFile::fake()->create('note.txt', 1, 'text/plain'),
    ], $headers)->assertStatus(422);
});

it('rejects a missing file with 422', function () {
    [, $headers] = deviceWithToken();

    $this->postJson('/api/ingest', [], $headers)->assertStatus(422);
});

it('requires authentication', function () {
    $this->postJson('/api/ingest', ['file' => fakeWav()])->assertUnauthorized();
});
