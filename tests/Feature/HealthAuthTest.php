<?php

use App\Models\Device;

it('serves /health publicly', function () {
    $this->getJson('/api/health')
        ->assertOk()
        ->assertExactJson([
            'status' => 'ok',
            'min_supported_version' => '1.0.0',
        ]);
});

it('rejects a protected route with no token', function () {
    $this->getJson('/api/nowplaying')->assertUnauthorized();
});

it('rejects a protected route with a bad token', function () {
    $this->withToken('bad')
        ->getJson('/api/nowplaying')
        ->assertUnauthorized();
});

it('accepts a valid device token and resolves the tenant', function () {
    $device = Device::factory()->create();
    $token = $device->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/nowplaying')
        ->assertOk()
        ->assertJson(['state' => 'setup']);
});

it('mints a usable token via the device:create command', function () {
    $this->artisan('device:create', ['name' => 'bench'])
        ->assertSuccessful();

    expect(Device::where('name', 'bench')->exists())->toBeTrue();
});
