<?php

use App\Models\DeviceEvent;
use App\Models\User;
use Illuminate\Support\Facades\Config;

function recognizedEvt(): array
{
    return json_decode(file_get_contents(base_path('tests/fixtures/recognized.json')), true);
}

beforeEach(function () {
    Config::set('nowplaying.cloudinary.cloud_name', 'kiwi');
});

it('records an ingest.match event with recognition latency on a match', function () {
    [$device, $headers] = deviceWithToken();
    fakeSongrec(recognizedEvt());

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    $e = DeviceEvent::where('device_id', $device->id)->where('type', 'ingest.match')->first();
    expect($e)->not->toBeNull()
        ->and($e->ok)->toBeTrue()
        ->and($e->title)->toBe('Get Lucky')
        ->and($e->latency_ms)->toBeGreaterThanOrEqual(0);
});

it('records an ingest.miss event on a miss', function () {
    [$device, $headers] = deviceWithToken();
    fakeSongrec(null);

    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    expect(DeviceEvent::where('device_id', $device->id)->where('type', 'ingest.miss')->where('ok', false)->exists())->toBeTrue();
});

it('records per-vendor meta.* events from the metadata worker', function () {
    [$device, $headers] = deviceWithToken();
    fakeSongrec(recognizedEvt());
    fakeItunes()->duration = 248;
    fakeLyrics()->result = ['lyrics' => 'la la', 'source' => 'lrclib'];

    // sync queue runs the job inline during ingest.
    $this->postJson('/api/ingest', ['file' => fakeWav()], $headers)->assertOk();

    $lyrics = DeviceEvent::where('device_id', $device->id)->where('type', 'meta.lyrics')->first();
    expect(DeviceEvent::where('device_id', $device->id)->where('type', 'meta.duration')->where('ok', true)->exists())->toBeTrue()
        ->and($lyrics->ok)->toBeTrue()
        ->and($lyrics->detail['source'])->toBe('lrclib');
});

it('computes ingest + vendor aggregates on the deviceData endpoint', function () {
    [$device] = deviceWithToken();
    DeviceEvent::record($device->id, 'ingest.match', ['ok' => true, 'latency_ms' => 1000]);
    DeviceEvent::record($device->id, 'ingest.match', ['ok' => true, 'latency_ms' => 2000]);
    DeviceEvent::record($device->id, 'ingest.miss', ['ok' => false, 'latency_ms' => 1500]);

    $this->actingAs(User::factory()->create());
    $body = $this->getJson("/dashboard/device/{$device->id}/data")->assertOk()->json();

    expect($body['ingest']['matches'])->toBe(2)
        ->and($body['ingest']['misses'])->toBe(1)
        ->and($body['ingest']['match_rate'])->toBe(67)          // 2/3
        ->and($body['ingest']['avg_recognize_ms'])->toBe(1500); // (1000+2000+1500)/3
});

it('guards the dashboard endpoints behind auth', function () {
    [$device] = deviceWithToken();

    $this->getJson('/dashboard/data')->assertUnauthorized();
    $this->getJson("/dashboard/device/{$device->id}/data")->assertUnauthorized();
});
