<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tile in a device's recent-plays ring (the idle mosaic). Persistence for
 * the pure RecentRing port; one row per (device_id, album_key).
 */
class RecentPlay extends Model
{
    protected $fillable = [
        'device_id', 'album_key', 'title', 'artist', 'album',
        'apple_id', 'cover_source_url', 'heard', 'last_heard_at',
    ];

    protected function casts(): array
    {
        return [
            'heard' => 'array',
            'last_heard_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
