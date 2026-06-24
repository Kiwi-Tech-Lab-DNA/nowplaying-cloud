<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/*
|--------------------------------------------------------------------------
| Shared feature helpers
|--------------------------------------------------------------------------
*/

use App\Models\Device;
use App\Recognition\SongrecClient;
use Illuminate\Http\UploadedFile;

/**
 * A mutable fake recognizer. Bound once and then mutated — re-binding the
 * container between HTTP requests doesn't propagate to the request path, so we
 * keep one instance and just flip its canned response.
 */
class FakeSongrec implements SongrecClient
{
    public ?array $response = null;

    public function recognize(string $wavContents): ?array
    {
        return $this->response;
    }
}

/** Set the fake recognizer's response (null = a miss). Binds the fake on first use. */
function fakeSongrec(?array $response): FakeSongrec
{
    $fake = app()->bound(SongrecClient::class) && app(SongrecClient::class) instanceof FakeSongrec
        ? app(SongrecClient::class)
        : tap(new FakeSongrec, fn ($f) => app()->instance(SongrecClient::class, $f));

    $fake->response = $response;

    return $fake;
}

function fakeWav(): UploadedFile
{
    return UploadedFile::fake()->create('today.wav', 12, 'audio/wav');
}

/** @return array{0: Device, 1: array<string,string>} the device and auth headers */
function deviceWithToken(): array
{
    $device = Device::factory()->create();

    return [$device, ['Authorization' => 'Bearer '.$device->createToken('t')->plainTextToken]];
}
