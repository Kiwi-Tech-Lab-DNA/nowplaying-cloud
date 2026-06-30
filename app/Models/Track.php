<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fleet-wide per-track metadata cache, keyed by the stable `track_id` stored in
 * the `apple_id` column (design §6). Written by FetchTrackMetadata; read by
 * `/nowplaying` (duration + lyrics_available) and `/lyrics`.
 */
class Track extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'apple_id';

    protected $keyType = 'string';

    protected $fillable = [
        'apple_id', 'collection_id', 'duration_s', 'lyrics', 'lyrics_source', 'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_s' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }
}
