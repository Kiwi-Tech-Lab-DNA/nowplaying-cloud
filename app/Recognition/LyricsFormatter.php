<?php

namespace App\Recognition;

/**
 * Decodes the raw lyrics string stored in `tracks.lyrics` into plain display
 * lines for the dashboard. The store holds whatever the resolver returned, in
 * one of two shapes:
 *   - lrclib: standard LRC, `[mm:ss.xx] text` per line.
 *   - netease_yrc: newline-delimited, mixing JSON credit lines
 *     (`{"t":..,"c":[{"tx":"…"}]}`) with karaoke lines that carry a `[start,dur]`
 *     line tag and per-word `(start,dur,0)` timing tags.
 * Plain text passes through untouched. Timing is dropped — this is for reading.
 */
class LyricsFormatter
{
    /** @return list<string> display lines (empty strings preserved as gaps) */
    public function toLines(string $raw, ?string $source = null): array
    {
        $out = [];

        foreach (preg_split('/\r\n|\r|\n/', trim($raw)) as $line) {
            $line = trim($line);
            if ($line === '') {
                $out[] = '';

                continue;
            }

            // netease credit lines are a JSON object: join the `tx` fragments.
            if ($line[0] === '{') {
                $obj = json_decode($line, true);
                if (is_array($obj) && isset($obj['c']) && is_array($obj['c'])) {
                    $out[] = trim(implode('', array_map(fn ($f) => $f['tx'] ?? '', $obj['c'])));

                    continue;
                }
            }

            // Strip a leading line tag ([mm:ss.xx] for LRC, [start,dur] for YRC),
            // then YRC per-word timing tags, then collapse the leftover spaces.
            $t = preg_replace('/^\[[^\]]*\]/', '', $line);
            $t = preg_replace('/\(\d+,\d+,\d+\)/', '', $t);
            $out[] = trim(preg_replace('/\s+/', ' ', $t));
        }

        // Drop trailing blank lines so the reader doesn't end on whitespace.
        while ($out !== [] && end($out) === '') {
            array_pop($out);
        }

        return $out;
    }
}
