<?php

namespace App\Recognition;

/**
 * Recognition IO boundary. Implemented by SongrecRecognizer in production;
 * swapped for a fake in tests so the request path never shells out.
 */
interface SongrecClient
{
    /**
     * Recognize raw WAV bytes. Returns the decoded Shazam JSON, or null on a
     * no-match / non-JSON result. Best-effort: must never raise onto the
     * request path.
     */
    public function recognize(string $wavContents): ?array;
}
