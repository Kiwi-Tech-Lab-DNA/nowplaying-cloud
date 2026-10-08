<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

/**
 * A Device is the tenant: one appliance = one tenant. Both ESP32 boards
 * authenticate as the same Device via a Sanctum token. See CONTEXT.md.
 */
class Device extends Model
{
    use HasApiTokens, HasFactory;

    protected $fillable = ['name', 'wled_host'];

    protected function casts(): array
    {
        return [
            'current_track' => 'array',
            'last_ingest_at' => 'datetime',
            'miss_count' => 'integer',
        ];
    }

    public function recentPlays(): HasMany
    {
        return $this->hasMany(RecentPlay::class);
    }

    /** The library modes this device reported + their curation (docs/builder.md §Cloud). */
    public function modes(): HasMany
    {
        return $this->hasMany(DeviceMode::class);
    }
}
