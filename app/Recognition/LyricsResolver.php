<?php

namespace App\Recognition;

/**
 * Lyrics IO boundary. Implemented by HttpLyricsResolver in production; faked in
 * tests so the metadata job never hits NetEase / LRCLIB. Best-effort, never
 * raises.
 */
interface LyricsResolver
{
    /**
     * Best-effort time-synced lyrics for a heard track, or null. Returns the
     * **raw** lrc/yrc string plus a source tag — the server never parses it
     * (Board 1's firmware does). Ports `recognizer.lookup_lyrics`.
     *
     * @return array{lyrics:string,source:string}|null `source` ∈ netease_yrc|lrclib
     */
    public function lookup(?string $artist, ?string $title, ?string $album = null, ?int $duration = null): ?array;
}
