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

    // RECENT_MAX: cap on the per-device recent-plays ring (idle mosaic).
    'recent_max' => (int) env('NP_RECENT_MAX', 90),

    // Path to the songrec binary (overridable for odd container layouts).
    'songrec_bin' => env('NP_SONGREC_BIN', 'songrec'),

    /*
    |--------------------------------------------------------------------------
    | Cover art (Cloudinary) — read in a later slice
    |--------------------------------------------------------------------------
    */

    'cloudinary' => [
        'cloud_name' => env('NP_CLOUDINARY_CLOUD_NAME'),
        // Cloudinary transform strings for the card (detail) and tile (mosaic).
        'card_transform' => env('NP_CLOUDINARY_CARD_TRANSFORM', 'w_600,h_600,c_fill,f_auto,q_auto'),
        'tile_transform' => env('NP_CLOUDINARY_TILE_TRANSFORM', 'w_300,h_300,c_fill,f_auto,q_auto'),
    ],

];
