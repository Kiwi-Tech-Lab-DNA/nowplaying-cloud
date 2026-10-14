<?php

return [

    /*
    |--------------------------------------------------------------------------
    | State-machine tunables (design doc §4)
    |--------------------------------------------------------------------------
    |
    | Server-derived state per device. Tune once Board 1's real ingest cadence
    | is known; T must exceed that cadence so an ordinary gap does not flip to
    | idle.
    */

    // Freshness timeout `T` (seconds): wall-clock since last ingest past which
    // a `playing` track folds into `idle`.
    'freshness_timeout' => (int) env('NP_FRESHNESS_TIMEOUT', 90),

    // IDLE_AFTER: consecutive misses at which the device reports `idle`.
    'idle_after' => (int) env('NP_IDLE_AFTER', 3),

    // RECOGNITION_LAG (seconds): calibration for the capture->recognize pipeline.
    // songrec's match `offset` is anchored to the START of Board 1's mic window, but
    // `last_ingest_at` is stamped ~one window + upload + recognition later. Without this
    // the displayed position runs that fixed amount BEHIND the actual playback. Tune to
    // taste (~13s measured; +5 on 2026-10-14 — songs still ended with ~5s on the timer).
    'recognition_lag_s' => (float) env('NP_RECOGNITION_LAG_S', 18),

    // RECENT_MAX: cap on the per-device recent-plays ring (idle mosaic).
    'recent_max' => (int) env('NP_RECENT_MAX', 90),

    // Path to the songrec binary (overridable for odd container layouts).
    'songrec_bin' => env('NP_SONGREC_BIN', 'songrec'),

    // Best-effort timeouts (seconds) for the metadata worker's vendor calls.
    // iTunes is on the duration/tracklist path; lyrics (NetEase/LRCLIB) is slow
    // and flaky but nothing waits on it, so it gets a generous window.
    'itunes_timeout' => (int) env('NP_ITUNES_TIMEOUT', 4),
    'lyrics_timeout' => (int) env('NP_LYRICS_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Cover art (Cloudinary) — read in a later slice
    |--------------------------------------------------------------------------
    */

    'cloudinary' => [
        'cloud_name' => env('NP_CLOUDINARY_CLOUD_NAME'),
        // Cloudinary transform strings for the card (detail) and tile (mosaic). Two board
        // constraints are baked in here:
        //  - Card output is 2x Board 2's COVER_DISP_MAX (400 px): the board's JPEGDEC is only
        //    correct on the HALF-scale path (800 -> 400). A source <= the 400 cap decodes at
        //    full scale and renders a corner-only frame, so keep card output comfortably above.
        //  - fl_progressive:none forces a BASELINE JPEG. JPEGDEC can't decode progressive
        //    JPEGs (Cloudinary's default) — it renders only the coarse DC scan => blurry.
        // f_auto stays literal: the board rewrites it to f_jpg per-fetch (JPEGDEC can't read WebP).
        'card_transform' => env('NP_CLOUDINARY_CARD_TRANSFORM', 'w_800,h_800,c_fill,f_auto,q_auto,fl_progressive:none'),
        'tile_transform' => env('NP_CLOUDINARY_TILE_TRANSFORM', 'w_300,h_300,c_fill,f_auto,q_auto,fl_progressive:none'),
    ],

];
