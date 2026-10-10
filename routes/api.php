<?php

use App\Http\Controllers\AlbumController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\IngestController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LyricsController;
use App\Http\Controllers\ModesController;
use App\Http\Controllers\NowPlayingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public health check for Traefik / fleet (design doc §3.5). No auth.
Route::get('/health', fn () => [
    'status' => 'ok',
    'min_supported_version' => '1.0.0',
]);

// Every other route requires a valid device Bearer token. The token resolves
// to the Device (tenant) via $request->user().
Route::middleware('auth:sanctum')->group(function () {
    // Board 1 uploads a mic window; recognized inline (slice 02).
    Route::post('/ingest', IngestController::class);

    // Board 2's read path: state, position, cover, recent mosaic (slice 03).
    Route::get('/nowplaying', NowPlayingController::class);

    // Tap-a-cover album detail; raw lyrics on track change (slice 04).
    Route::get('/album/{id}', AlbumController::class);
    Route::get('/lyrics', LyricsController::class);

    // Board 2's STOP button: the music stopped but the throttle would hold the song for its
    // whole length — count the device as idle now. The next match clears it (miss_count = 0).
    Route::post('/stop', function (Request $request) {
        $request->user()->forceFill(['miss_count' => (int) config('nowplaying.idle_after')])->save();

        return response()->noContent();
    });

    // Pi display's mode-knob labels, resolved via the board through the cloud (the Pi can't
    // reach the board directly — AP client isolation). See ModesController.
    Route::get('/modes', ModesController::class);

    // Builder catalog: the Pi reports Board 1's library, reads back the operator-curated
    // subset (+ labels) and caches it as catalog.json. See docs/builder.md §Cloud.
    Route::put('/library', LibraryController::class);
    Route::get('/catalog', CatalogController::class);
});
