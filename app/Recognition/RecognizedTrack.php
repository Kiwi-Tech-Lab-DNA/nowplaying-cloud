<?php

namespace App\Recognition;

/**
 * A track parsed out of a songrec/Shazam response. Plain value object — the
 * PHP shape of `recognizer.extract`'s dict. Any field may be null; only the
 * presence of a `title` makes the recognition a match (see RecognitionParser).
 */
class RecognizedTrack
{
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $artist = null,
        public readonly ?string $album = null,
        public readonly ?string $year = null,
        public readonly ?string $url = null,
        public readonly ?string $coverSourceUrl = null,
        public readonly ?string $appleId = null,
        public readonly ?float $offset = null,
    ) {}

    /**
     * The stable current-track key (design doc §3.1/§3.2): the Apple Music id
     * when present, else a synthetic `artist|title` hash.
     */
    public function trackId(): string
    {
        if ($this->appleId !== null && $this->appleId !== '') {
            return $this->appleId;
        }

        return 'syn_'.substr(hash('sha256', $this->artist.'|'.$this->title), 0, 16);
    }

    /** Whether this recognition counts as a match (Shazam returned a titled track). */
    public function matched(): bool
    {
        return $this->title !== null && $this->title !== '';
    }

    /** The JSON shape persisted to `devices.current_track`. */
    public function toArray(): array
    {
        return [
            'track_id' => $this->trackId(),
            'title' => $this->title,
            'artist' => $this->artist,
            'album' => $this->album,
            'year' => $this->year,
            'url' => $this->url,
            'apple_id' => $this->appleId,
            'offset' => $this->offset,
            'cover_source_url' => $this->coverSourceUrl,
        ];
    }
}
