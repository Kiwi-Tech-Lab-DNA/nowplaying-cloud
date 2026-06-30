<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // The metadata queue runs `sync` in tests, so an ingest fires
        // FetchTrackMetadata inline. Default-fake its vendor IO (iTunes / NetEase /
        // LRCLIB) across every feature test so the suite never touches the network;
        // tests opt into specific metadata by mutating fakeItunes()/fakeLyrics().
        fakeItunes();
        fakeLyrics();
        Http::preventStrayRequests();
    })
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/*
|--------------------------------------------------------------------------
| Shared feature helpers
|--------------------------------------------------------------------------
*/

use App\Models\Device;
use App\Recognition\ItunesClient;
use App\Recognition\LyricsResolver;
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

/**
 * A mutable fake iTunes client — bound once and mutated, like FakeSongrec (a
 * mid-test re-bind wouldn't reach the queued job / request path). Canned
 * duration, an album payload (collection_id → album dict), and a collectionId.
 */
class FakeItunes implements ItunesClient
{
    public ?int $duration = null;

    public mixed $collectionId = null;

    public ?array $album = null; // the lookupAlbum return for $this->collectionId

    public int $resolveCalls = 0; // how many times the album resolve was hit

    public function lookupDuration(?string $appleId, ?string $artist, ?string $title): ?int
    {
        return $this->duration;
    }

    public function resolveCollectionId(?string $appleId, ?string $artist, ?string $title): mixed
    {
        $this->resolveCalls++;

        return $this->collectionId;
    }

    public function lookupAlbum(mixed $collectionId): ?array
    {
        return $this->album;
    }
}

/** A mutable fake lyrics resolver: one canned `{lyrics, source}` (or null). */
class FakeLyrics implements LyricsResolver
{
    public ?array $result = null;

    public function lookup(?string $artist, ?string $title, ?string $album = null, ?int $duration = null): ?array
    {
        return $this->result;
    }
}

/** Bind/mutate the fake iTunes client. */
function fakeItunes(): FakeItunes
{
    return app()->bound(ItunesClient::class) && app(ItunesClient::class) instanceof FakeItunes
        ? app(ItunesClient::class)
        : tap(new FakeItunes, fn ($f) => app()->instance(ItunesClient::class, $f));
}

/** Bind/mutate the fake lyrics resolver. */
function fakeLyrics(): FakeLyrics
{
    return app()->bound(LyricsResolver::class) && app(LyricsResolver::class) instanceof FakeLyrics
        ? app(LyricsResolver::class)
        : tap(new FakeLyrics, fn ($f) => app()->instance(LyricsResolver::class, $f));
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
