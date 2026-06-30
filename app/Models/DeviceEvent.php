<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row in a device's activity log (see the migration). Append-only from the
 * ingest path + metadata worker; read by the board detail view. `record()` is
 * the single write helper and keeps the table bounded per device.
 */
class DeviceEvent extends Model
{
    public const UPDATED_AT = null; // append-only; created_at only

    /** Per-device retention cap, trimmed probabilistically on write. */
    public const CAP = 1000;

    protected $fillable = [
        'device_id', 'type', 'ok', 'latency_ms', 'track_id', 'title', 'artist', 'detail',
    ];

    protected function casts(): array
    {
        return [
            'ok' => 'boolean',
            'detail' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Append an event for a device. Best-effort: instrumentation must never break
     * the ingest/job it observes, so a failed write is swallowed.
     */
    public static function record(int $deviceId, string $type, array $attrs = []): void
    {
        try {
            static::create(['device_id' => $deviceId, 'type' => $type] + $attrs);

            // ponytail: probabilistic trim keeps the table ~bounded with no scheduler
            // and no count-query per write. CAP is a soft ceiling, not exact.
            if (random_int(1, 20) === 1) {
                $keep = static::where('device_id', $deviceId)
                    ->orderByDesc('id')->limit(self::CAP)->pluck('id');
                static::where('device_id', $deviceId)->whereNotIn('id', $keep)->delete();
            }
        } catch (\Throwable $e) {
            // swallow — observability must not take down the path it watches
        }
    }
}
