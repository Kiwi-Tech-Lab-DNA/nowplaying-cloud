<?php

namespace App\Recognition;

/**
 * Builds Cloudinary fetch/transform delivery URLs from an Apple cover source URL
 * (design §7). The single cover-art swap-point: Cloudinary lazily fetches +
 * caches + resizes the artwork, so no art bytes touch this service and the Apple
 * CDN stays hidden from the device.
 *
 * Shape: https://res.cloudinary.com/<cloud>/image/fetch/<transform>/<source>
 */
class CloudinaryUrlBuilder
{
    public const CARD = 'card';

    public const TILE = 'tile';

    public function __construct(
        private readonly ?string $cloudName,
        private readonly string $cardTransform,
        private readonly string $tileTransform,
    ) {}

    public static function fromConfig(array $config): self
    {
        return new self(
            cloudName: $config['cloud_name'] ?? null,
            cardTransform: $config['card_transform'] ?? 'w_480,c_fill,f_auto,q_auto',
            tileTransform: $config['tile_transform'] ?? 'w_160,c_fill,f_auto,q_auto',
        );
    }

    /** Card-sized (now-playing / album detail) or tile-sized (mosaic). Null source ⇒ null. */
    public function build(?string $sourceUrl, string $size = self::CARD): ?string
    {
        if ($sourceUrl === null || $sourceUrl === '' || ! $this->cloudName) {
            return null;
        }

        $transform = $size === self::TILE ? $this->tileTransform : $this->cardTransform;

        return sprintf(
            'https://res.cloudinary.com/%s/image/fetch/%s/%s',
            $this->cloudName,
            $transform,
            $this->highResSource($sourceUrl),
        );
    }

    /**
     * Apple art URLs end in a `{W}x{H}{crop}.jpg` size segment (e.g. `400x400cc.jpg`,
     * `100x100bb.jpg`) — whatever size songrec/iTunes happened to hand us. Normalize that
     * up to a high-res original so Cloudinary downscales (sharp) to the card/tile transform
     * instead of upscaling a small source (soft). The numeric `NxN` token is unique to the
     * size segment in these URLs, so a plain swap is safe.
     */
    private function highResSource(string $sourceUrl): string
    {
        return preg_replace('/\d+x\d+(?=[a-z]*\.(jpg|jpeg|png)\b)/i', '800x800', $sourceUrl) ?? $sourceUrl;
    }
}
