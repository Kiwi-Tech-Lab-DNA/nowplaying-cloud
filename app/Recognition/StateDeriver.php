<?php

namespace App\Recognition;

use Carbon\CarbonInterface;

/**
 * Derives a device's reported state from its stored signals — never stored as an
 * enum (design §4). Ports the appliance's `np_idle` miss-run rule and adds the
 * server-only freshness timeout `T` (the stand-in for the Pi's silence shortcut:
 * when the room goes quiet, ingests stop and no signal arrives).
 */
class StateDeriver
{
    public const SETUP = 'setup';

    public const PLAYING = 'playing';

    public const IDLE = 'idle';

    /**
     * @param  array|null  $currentTrack  the device's current_track (null ⇒ never matched)
     * @param  CarbonInterface|null  $lastIngestAt  wall-clock of the last ingest
     * @param  int  $missCount  consecutive recognition misses
     * @param  CarbonInterface  $now
     * @param  int  $freshnessTimeout  `T`, seconds
     * @param  int  $idleAfter  `IDLE_AFTER`
     */
    public function derive(
        ?array $currentTrack,
        ?CarbonInterface $lastIngestAt,
        int $missCount,
        CarbonInterface $now,
        int $freshnessTimeout,
        int $idleAfter,
    ): string {
        // Never had a successful ingest → onboarding.
        if ($currentTrack === null || $lastIngestAt === null) {
            return self::SETUP;
        }

        // Freshness timeout: a track folds into idle once ingests stop arriving.
        if ($now->diffInSeconds($lastIngestAt, absolute: true) > $freshnessTimeout) {
            return self::IDLE;
        }

        // A run of misses (room had sound, nothing recognized).
        if ($missCount >= $idleAfter) {
            return self::IDLE;
        }

        return self::PLAYING;
    }
}
