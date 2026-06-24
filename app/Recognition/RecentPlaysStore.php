<?php

namespace App\Recognition;

use App\Models\Device;
use App\Models\RecentPlay;
use Illuminate\Support\Facades\DB;

/**
 * Persists the RecentRing port to the `recent_plays` table. Reuses the pure
 * module's album-key + heard-merge logic so the dedup/move-to-top/heard
 * semantics stay identical to the appliance oracle; the DB just supplies
 * newest-first ordering (by `last_heard_at`) and the cap.
 */
class RecentPlaysStore
{
    public function __construct(private readonly RecentRing $ring) {}

    /** Record a just-matched track on the device's ring (the `remember` write-path). */
    public function record(Device $device, RecognizedTrack $track, int $cap = RecentRing::RECENT_MAX): void
    {
        if ($track->coverSourceUrl === null) {
            return; // mirror np_idle: the mosaic only ever holds real art
        }

        $info = $track->toArray();
        $key = $this->ring->albumKey($info);
        $ident = $this->ring->heardIdent($info);

        DB::transaction(function () use ($device, $track, $info, $key, $ident, $cap) {
            $existing = $device->recentPlays()->where('album_key', $key)->lockForUpdate()->first();

            if ($existing) {
                // Move the existing (first-seen) tile to the top; accumulate heard.
                $existing->heard = $this->ring->addHeard($existing->heard ?? [], $ident);
                $existing->last_heard_at = now();
                $existing->save();
            } else {
                $device->recentPlays()->create([
                    'album_key' => $key,
                    'title' => $track->title,
                    'artist' => $track->artist,
                    'album' => $track->album,
                    'apple_id' => $track->appleId,
                    'cover_source_url' => $track->coverSourceUrl,
                    'heard' => $this->ring->addHeard([], $ident),
                    'last_heard_at' => now(),
                ]);
            }

            // Trim to the newest $cap tiles.
            $keepIds = $device->recentPlays()
                ->orderByDesc('last_heard_at')->orderByDesc('id')
                ->limit($cap)->pluck('id');
            $device->recentPlays()->whereNotIn('id', $keepIds)->delete();
        });
    }

    /**
     * The newest-first mosaic entries, with the now-playing top tile dropped when
     * it matches $nowInfo (mosaic_entries semantics). Returns RecentPlay models.
     *
     * @return RecentPlay[]
     */
    public function mosaic(Device $device, ?array $nowInfo = null): array
    {
        $rows = $device->recentPlays()
            ->orderByDesc('last_heard_at')->orderByDesc('id')
            ->get()->all();

        if ($nowInfo && $rows !== [] && $rows[0]->album_key === $this->ring->albumKey($nowInfo)) {
            return array_slice($rows, 1);
        }

        return $rows;
    }
}
