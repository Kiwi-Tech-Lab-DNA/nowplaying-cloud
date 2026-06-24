<?php

namespace App\Recognition;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The live lyrics client. A port of `recognizer.lookup_lyrics` (+ `_title_variants`
 * / `_norm_title` / `_netease_word_lyrics` / `_lrclib_search`): prefer NetEase
 * word-level `yrc`, fall back to LRCLIB line-level LRC, else null. Returns the raw
 * string and its source — never parses it.
 *
 * Best-effort like the appliance: every hop is guarded so a network/JSON/timeout
 * failure degrades to the next source (and ultimately null), never raising onto
 * the queue.
 */
class HttpLyricsResolver implements LyricsResolver
{
    private const LRCLIB = 'https://lrclib.net/api/';

    // NetEase 'yrc' carries per-WORD timing; needs a Referer header or it 400s.
    private const NETEASE = 'https://music.163.com/api/';

    private const NETEASE_HEADERS = ['User-Agent' => 'Mozilla/5.0', 'Referer' => 'https://music.163.com'];

    public function __construct(private readonly int $timeout = 10) {}

    public function lookup(?string $artist, ?string $title, ?string $album = null, ?int $duration = null): ?array
    {
        if ($title === null || $title === '') {
            return null;
        }

        $yrc = $this->neteaseWordLyrics($artist, $title, $duration);
        if ($yrc !== null) {
            return ['lyrics' => $yrc, 'source' => 'netease_yrc'];
        }

        foreach ($this->titleVariants($title) as $tname) {   // no word-level → LRCLIB line-level
            $lrc = $this->lrclibSearch($artist, $tname, $duration);
            if ($lrc !== null) {
                return ['lyrics' => $lrc, 'source' => 'lrclib'];
            }
        }

        return null;
    }

    /**
     * NetEase word-level 'yrc' for a track, or null. Searches by artist+title,
     * keeps results whose normalized title matches, prefers the closest duration,
     * and returns the first that actually carries a yrc.
     */
    private function neteaseWordLyrics(?string $artist, ?string $title, ?int $duration): ?string
    {
        try {
            $term = trim(($artist ?? '').' '.($title ?? ''));
            $data = $this->getJson(self::NETEASE.'search/get', ['s' => $term, 'type' => 1, 'limit' => 10], self::NETEASE_HEADERS);
            $songs = $data['result']['songs'] ?? [];
            $songs = is_array($songs) ? $songs : [];

            $want = $this->normTitle($title);
            $cands = array_values(array_filter($songs, fn ($s) => $want !== '' && str_contains($this->normTitle($s['name'] ?? null), $want)));
            if ($cands === []) {
                $cands = $songs;
            }
            if ($duration) {
                usort($cands, fn ($a, $b) => abs(($a['duration'] ?? 0) / 1000.0 - $duration) <=> abs(($b['duration'] ?? 0) / 1000.0 - $duration));
            }

            // Try the best few duration-matches: different releases share a duration
            // but only some carry word-level timing.
            foreach (array_slice($cands, 0, 4) as $s) {
                $sid = $s['id'] ?? null;
                if (! $sid) {
                    continue;
                }
                $ly = $this->getJson(self::NETEASE.'song/lyric/v1', ['id' => $sid, 'lv' => 1, 'yv' => 1], self::NETEASE_HEADERS);
                $yrc = $ly['yrc']['lyric'] ?? null;
                if (is_string($yrc) && $yrc !== '') {
                    return $yrc;
                }
            }

            return null;
        } catch (\Throwable $e) {            // network / JSON / timeout — all best-effort
            Log::warning('netease lyrics failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Synced LRC for one artist+title via LRCLIB search, or null. Prefers the
     * closest-duration result when known (LRCLIB hosts several versions).
     */
    private function lrclibSearch(?string $artist, ?string $title, ?int $duration): ?string
    {
        try {
            $results = $this->getJson(self::LRCLIB.'search', ['track_name' => $title ?? '', 'artist_name' => $artist ?? ''],
                ['User-Agent' => 'now-playing/1.0 (https://github.com/now-playing)']);
            $cands = array_values(array_filter(is_array($results) ? $results : [], fn ($r) => ! empty($r['syncedLyrics'])));
            if ($cands !== [] && $duration) {
                usort($cands, fn ($a, $b) => abs(($a['duration'] ?? 0) - $duration) <=> abs(($b['duration'] ?? 0) - $duration));
            }

            return $cands === [] ? null : ($cands[0]['syncedLyrics'] ?? null);
        } catch (\Throwable $e) {            // network / JSON / timeout — all best-effort
            Log::warning('lrclib lyrics failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Title strings to try against LRCLIB, best first: as-is, then with a trailing
     * parenthetical/bracketed qualifier stripped ('(Remastered 2011)', '(Live)').
     *
     * @return list<string>
     */
    private function titleVariants(string $title): array
    {
        $variants = [$title];
        $stripped = trim(preg_replace('/\s*[\(\[][^\(\[]*[\)\]]\s*$/', '', $title) ?? '');
        if ($stripped !== '' && $stripped !== $title) {
            $variants[] = $stripped;
        }

        return $variants;
    }

    /**
     * Lowercased title with any '(Live)'/'(Remastered…)' qualifier and punctuation
     * stripped — for loosely matching a Shazam title to a NetEase result.
     */
    private function normTitle(?string $t): string
    {
        $t = preg_replace('/[\(\[].*?[\)\]]/', '', (string) $t);
        $t = mb_strtolower((string) $t);

        return trim(preg_replace('/[^a-z0-9 ]/', '', $t) ?? '');
    }

    /** One JSON GET → decoded array, or [] on a non-array body. Caller guards throws. */
    private function getJson(string $url, array $query, array $headers): array
    {
        $json = Http::timeout($this->timeout)->withHeaders($headers)->get($url, $query)->json();

        return is_array($json) ? $json : [];
    }
}
