<?php

namespace App\Recognition;

/**
 * The newest-first recent-plays ring backing the idle mosaic. A pure port of
 * `../nowplaying/np_idle.py` (`remember` / `_album_key` / `_heard` / `mosaic_entries`);
 * oracle: `test_np_idle.py`. The board-rendering bits (`idle_level`) are not
 * ported.
 *
 * Entries are `['info' => array, 'art' => mixed]`. Dedup is by album-key so
 * several tracks off one record collapse to a single tile; a returning album
 * moves its existing (first-seen) tile to the top and records the newly-heard
 * track on that tile's `heard` list.
 */
class RecentRing
{
    public const RECENT_MAX = 90;

    /**
     * Identity for mosaic dedup: an album (per artist) when known, else the
     * track. Returned as a stable string so it can also key `recent_plays`.
     * `("album",artist,album)` or `("track",artist,title)`, case/space-normalized.
     */
    public function albumKey(array $info): string
    {
        $artist = $this->norm($info['artist'] ?? '');
        $album = $this->norm($info['album'] ?? '');

        return $album !== ''
            ? json_encode(['album', $artist, $album])
            : json_encode(['track', $artist, $this->norm($info['title'] ?? '')]);
    }

    /**
     * Push a just-recognized (info, art) onto the newest-first $recent ring and
     * return the new ring. No-ops on missing info or a null cover. Dedups by
     * album-key (returning album → move first-seen tile to top, record heard).
     */
    public function remember(array $recent, ?array $info, mixed $art, int $cap = self::RECENT_MAX): array
    {
        if (! $info || $art === null) {
            return $recent;
        }

        $key = $this->albumKey($info);
        $ident = $this->heardIdent($info);

        foreach ($recent as $idx => $entry) {
            if ($this->albumKey($entry['info']) === $key) {
                $entry['info']['heard'] = $this->addHeard($entry['info']['heard'] ?? [], $ident);
                // Move the existing (first-seen) tile to the top; keep its info/art.
                array_splice($recent, $idx, 1);
                array_unshift($recent, $entry);

                return $recent;
            }
        }

        $info['heard'] = $this->addHeard($info['heard'] ?? [], $ident);
        array_unshift($recent, ['info' => $info, 'art' => $art]);

        return array_slice($recent, 0, $cap);
    }

    /**
     * The newest-first entries that back the mosaic. When $info is the
     * now-playing track and owns the newest tile (same album-key), drop that tile
     * so the now-playing strip doesn't show the same cover twice.
     */
    public function mosaicEntries(array $recent, ?array $info = null): array
    {
        if ($info && $recent !== [] && $this->albumKey($recent[0]['info']) === $this->albumKey($info)) {
            return array_slice($recent, 1);
        }

        return $recent;
    }

    /** The minimal identity used to match a heard track against a tracklist later. */
    public function heardIdent(array $info): array
    {
        return ['apple_id' => $info['apple_id'] ?? null, 'title' => $info['title'] ?? null];
    }

    /** Record $ident in a heard list (deduped by apple_id, else normalized title). */
    public function addHeard(array $heard, array $ident): array
    {
        foreach ($heard as $h) {
            if ($this->sameHeard($h, $ident)) {
                return $heard;
            }
        }
        $heard[] = $ident;

        return $heard;
    }

    private function sameHeard(array $a, array $b): bool
    {
        if (! empty($a['apple_id']) && ! empty($b['apple_id'])) {
            return (string) $a['apple_id'] === (string) $b['apple_id'];
        }

        return $this->norm($a['title'] ?? '') === $this->norm($b['title'] ?? '');
    }

    private function norm(?string $s): string
    {
        return strtolower(trim((string) $s));
    }
}
