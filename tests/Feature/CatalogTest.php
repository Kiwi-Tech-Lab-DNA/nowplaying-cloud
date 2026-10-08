<?php

use App\Models\Device;
use App\Models\DeviceMode;
use App\Models\User;

$library = [
    'panel' => ['3' => ['n' => 'Mountain', 'audio' => true], '35' => ['n' => 'Solid', 'audio' => false]],
    'strip' => ['120' => ['n' => 'Gravcenter', 'audio' => true]],
];

it('rejects library and catalog without a token', function () use ($library) {
    $this->putJson('/api/library', $library)->assertUnauthorized();
    $this->getJson('/api/catalog')->assertUnauthorized();
});

it('upserts the library and preserves enabled/label on a re-PUT', function () use ($library) {
    [$device, $h] = deviceWithToken();

    $this->putJson('/api/library', $library, $h)->assertNoContent();
    expect(DeviceMode::where('device_id', $device->id)->count())->toBe(3);

    DeviceMode::where('device_id', $device->id)->where('slot', 35)->update(['enabled' => false, 'label' => 'Plain']);

    // renamed Mountain, dropped Gravcenter, added Pixels
    $next = ['panel' => ['3' => ['n' => 'Peak', 'audio' => true], '35' => ['n' => 'Solid', 'audio' => false]],
        'strip' => ['121' => ['n' => 'Pixels', 'audio' => false]]];
    $this->putJson('/api/library', $next, $h)->assertNoContent();

    $rows = DeviceMode::where('device_id', $device->id)->orderBy('slot')->get()->keyBy('slot');
    expect($rows->keys()->all())->toBe([3, 35, 121])
        ->and($rows[3]->name)->toBe('Peak')
        ->and($rows[35]->enabled)->toBeFalse()
        ->and($rows[35]->label)->toBe('Plain')
        ->and($rows[121]->segment)->toBe('strip');

    // a body missing a segment is refused, not treated as "everything gone"
    $this->putJson('/api/library', ['panel' => []], $h)->assertUnprocessable();
    expect(DeviceMode::where('device_id', $device->id)->count())->toBe(3);
});

it('serves the catalog as the enabled, relabelled subset of the library', function () use ($library) {
    [$device, $h] = deviceWithToken();

    $this->getJson('/api/catalog', $h)->assertOk()->assertExactJson(['panel' => [], 'strip' => []]);
    expect($this->getJson('/api/catalog', $h)->getContent())->toBe('{"panel":{},"strip":{}}');

    $this->putJson('/api/library', $library, $h);
    DeviceMode::where('device_id', $device->id)->where('slot', 35)->update(['enabled' => false]);
    DeviceMode::where('device_id', $device->id)->where('slot', 120)->update(['label' => 'Centre']);

    $this->getJson('/api/catalog', $h)->assertOk()->assertExactJson([
        'panel' => ['3' => ['n' => 'Mountain', 'audio' => true]],
        'strip' => ['120' => ['n' => 'Centre', 'audio' => true]],
    ]);
});

it('round-trips the dashboard catalog form', function () use ($library) {
    [$device, $h] = deviceWithToken();
    $this->putJson('/api/library', $library, $h);
    $this->actingAs(User::factory()->create());

    $this->get("/dashboard/device/{$device->id}")->assertOk()->assertSee('Mountain')->assertSee('Gravcenter');

    // untick Solid, relabel Mountain, blank label = none
    $this->post("/dashboard/device/{$device->id}/catalog", [
        'enabled' => ['panel' => ['3' => '1'], 'strip' => ['120' => '1']],
        'label' => ['panel' => ['3' => ' Peak ', '35' => ''], 'strip' => ['120' => '']],
    ])->assertRedirect();

    // (the session user stays resolved for the rest of the test, so check the rows, not /api/catalog)
    $rows = DeviceMode::where('device_id', $device->id)->get()->keyBy('slot');
    expect($rows[3]->enabled)->toBeTrue()->and($rows[3]->label)->toBe('Peak')
        ->and($rows[35]->enabled)->toBeFalse()->and($rows[35]->label)->toBeNull()
        ->and($rows[120]->enabled)->toBeTrue()->and($rows[120]->label)->toBeNull();
    $this->get("/dashboard/device/{$device->id}")->assertSee('value="Peak"', false);
});
