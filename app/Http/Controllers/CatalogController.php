<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /catalog — the enabled subset of the device's reported library, in library.json's
 * shape so the Slint app can cache it as /etc/nowplaying/catalog.json and read it in place
 * of the full library. `n` is the operator's label when set. `{}` per segment until the
 * device has reported.
 */
class CatalogController
{
    public function __invoke(Request $request): JsonResponse
    {
        $out = ['panel' => [], 'strip' => []];
        foreach ($request->user()->modes()->where('enabled', true)->orderBy('slot')->get() as $m) {
            $out[$m->segment][(string) $m->slot] = ['n' => $m->label ?? $m->name, 'audio' => $m->audio];
        }

        return response()->json(array_map(fn ($s) => (object) $s, $out));
    }
}
