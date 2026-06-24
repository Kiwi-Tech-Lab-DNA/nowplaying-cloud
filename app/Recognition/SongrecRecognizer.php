<?php

namespace App\Recognition;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Shells out to the `songrec` binary, mirroring the appliance's
 * `songid.recognize` (../songid/songid.py): write the bytes to a temp WAV, run
 * `songrec audio-file-to-recognized-song <wav>`, decode stdout as JSON.
 *
 * Best-effort: any failure (binary missing, non-zero exit, non-JSON) returns
 * null rather than raising — recognition must never break /ingest.
 */
class SongrecRecognizer implements SongrecClient
{
    public function __construct(
        private readonly string $binary = 'songrec',
        private readonly int $timeout = 30,
    ) {}

    public function recognize(string $wavContents): ?array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'np_').'.wav';
        file_put_contents($tmp, $wavContents);

        try {
            $process = new Process(
                [$this->binary, 'audio-file-to-recognized-song', $tmp],
                timeout: $this->timeout,
            );
            $process->run();

            if (! $process->isSuccessful()) {
                Log::warning('songrec failed', ['stderr' => trim($process->getErrorOutput())]);

                return null;
            }

            $decoded = json_decode($process->getOutput(), true);

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable $e) {
            Log::warning('songrec threw', ['error' => $e->getMessage()]);

            return null;
        } finally {
            @unlink($tmp);
        }
    }
}
