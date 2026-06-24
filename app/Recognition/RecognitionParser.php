<?php

namespace App\Recognition;

/**
 * Shazam JSON → RecognizedTrack. A null-safe PHP port of the appliance's
 * `recognizer.extract` / `match_offset` / `apple_music_id` (the test oracle is
 * `../nowplaying/test_recognizer.py`). Pure: no IO, never throws on shape.
 */
class RecognitionParser
{
    /** Returns null when the response carries no `track` (a no-match / undecodable). */
    public function parse(?array $json): ?RecognizedTrack
    {
        $track = $json['track'] ?? null;

        if (! is_array($track) || $track === []) {
            return null;
        }

        $images = is_array($track['images'] ?? null) ? $track['images'] : [];

        [$album, $year] = $this->albumAndYear($track);

        return new RecognizedTrack(
            title: $this->str($track['title'] ?? null),
            artist: $this->str($track['subtitle'] ?? null),
            album: $album,
            year: $year,
            url: $this->str($track['url'] ?? null),
            coverSourceUrl: $this->str($images['coverarthq'] ?? null) ?? $this->str($images['coverart'] ?? null),
            appleId: $this->appleMusicId($track),
            offset: $this->matchOffset($json),
        );
    }

    /** Port of `apple_music_id`: first applemusicplay action with a truthy id. */
    private function appleMusicId(array $track): ?string
    {
        $actions = (is_array($track['hub'] ?? null) ? ($track['hub']['actions'] ?? null) : null);

        foreach (is_array($actions) ? $actions : [] as $action) {
            if (! is_array($action)) {
                continue;
            }
            if (($action['type'] ?? null) === 'applemusicplay' && ! empty($action['id'])) {
                return (string) $action['id'];
            }
        }

        return null;
    }

    /** Port of `match_offset`: the first numeric `matches[].offset`, in seconds. */
    private function matchOffset(array $json): ?float
    {
        foreach (is_array($json['matches'] ?? null) ? $json['matches'] : [] as $match) {
            $offset = is_array($match) ? ($match['offset'] ?? null) : null;
            if (is_int($offset) || is_float($offset)) {
                return (float) $offset;
            }
        }

        return null;
    }

    /** Album / year from `sections[].metadata` (keyed case-insensitively by title). */
    private function albumAndYear(array $track): array
    {
        $album = null;
        $year = null;

        foreach (is_array($track['sections'] ?? null) ? $track['sections'] : [] as $section) {
            $metadata = is_array($section) ? ($section['metadata'] ?? null) : null;
            foreach (is_array($metadata) ? $metadata : [] as $md) {
                if (! is_array($md)) {
                    continue;
                }
                $key = strtolower((string) ($md['title'] ?? ''));
                if ($key === 'album') {
                    $album = $this->str($md['text'] ?? null);
                } elseif ($key === 'released' || $key === 'year') {
                    $year = $this->str($md['text'] ?? null);
                }
            }
        }

        return [$album, $year];
    }

    /** Coerce to a non-empty string, or null. */
    private function str(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        $value = (string) $value;

        return $value === '' ? null : $value;
    }
}
