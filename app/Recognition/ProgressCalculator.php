<?php

namespace App\Recognition;

/**
 * Pure timing helpers, ported from `../nowplaying/np_progress.py`
 * (`live_position` / `clamp_duration`). Oracle: `test_np_progress.py`.
 *
 * `position_s` is server-relative (design §3.2): offset + (now − last_ingest_at),
 * computed by the caller and passed here as `elapsed`.
 */
class ProgressCalculator
{
    /** Plausible song length band, in seconds. Outside ⇒ "unknown". */
    public const MIN_SECS = 30;

    public const MAX_SECS = 900;

    /**
     * Current playback position: where the match landed (offset) plus the
     * wall-clock seconds since, capped at the track length and floored at 0.
     */
    public function livePosition(?float $offset, ?float $duration, ?float $elapsed): float
    {
        $position = ($offset ?? 0.0) + ($elapsed ?? 0.0);

        if ($duration !== null) {
            $position = min($position, $duration);
        }

        return max(0.0, $position);
    }

    /** Track length in ms → whole seconds, or null if missing/implausible. */
    public function clampDuration(mixed $ms): ?int
    {
        if (! is_int($ms) && ! is_float($ms)) {
            return null;
        }

        $secs = (int) round($ms / 1000);

        return ($secs >= self::MIN_SECS && $secs <= self::MAX_SECS) ? $secs : null;
    }
}
