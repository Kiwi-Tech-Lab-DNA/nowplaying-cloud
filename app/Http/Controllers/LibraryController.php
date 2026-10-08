<?php

namespace App\Http\Controllers;

use App\Models\DeviceMode;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * PUT /library — the device reports Board 1's library.json verbatim
 * (`{"panel":{"3":{"n":"Mountain","audio":true},…},"strip":{…}}`). Name/audio are upserted
 * per slot; the operator's `enabled`/`label` survive a re-PUT; slots gone from the library
 * are dropped. Both segments must be present so a truncated body can't wipe the curation.
 */
class LibraryController
{
    public function __invoke(Request $request): Response
    {
        $lib = $request->validate(['panel' => 'present|array', 'strip' => 'present|array']);
        $device = $request->user();

        foreach (['panel', 'strip'] as $seg) {
            $slots = [];
            foreach ($lib[$seg] as $slot => $e) {
                if (! is_array($e) || ! is_string($e['n'] ?? null)) {
                    continue;
                }
                $slots[] = (int) $slot;
                DeviceMode::updateOrCreate(
                    ['device_id' => $device->id, 'segment' => $seg, 'slot' => (int) $slot],
                    ['name' => $e['n'], 'audio' => (bool) ($e['audio'] ?? false)],
                );
            }
            DeviceMode::where('device_id', $device->id)->where('segment', $seg)->whereNotIn('slot', $slots)->delete();
        }

        return response()->noContent();
    }
}
