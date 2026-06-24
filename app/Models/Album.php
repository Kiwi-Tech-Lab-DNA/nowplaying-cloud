<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fleet-wide album tracklist cache, keyed by Apple `collection_id` (design §6).
 * Written by FetchTrackMetadata / AlbumLibrary, read by `/album/{id}`.
 */
class Album extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'collection_id';

    protected $keyType = 'string';

    protected $fillable = [
        'collection_id', 'title', 'artist', 'cover_source_url', 'payload', 'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'fetched_at' => 'datetime',
        ];
    }
}
