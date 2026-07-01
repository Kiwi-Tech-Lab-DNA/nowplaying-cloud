<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * GET /modes — the Pi display's mode-knob label list, resolved server-side.
 *
 * The Pi CANNOT reach the WLED board directly (both are WiFi clients and the AP isolates
 * them), so — unlike the operator dashboard, whose browser is on a network that reaches the
 * board — the Pi reads the board's cycle order THROUGH the cloud, which can reach both. We
 * fetch the board's /npcycle.json + /presets.json (using the device's stored wled_host),
 * build `["Mountain","Twinkle",…,"Lyrics"]`, and hand the Pi a ready list. `modes: null` =
 * no host / board unreachable → the Pi keeps its hardcoded fallback.
 */
class ModesController
{
    public function __invoke(Request $request): JsonResponse
    {
        $device = $request->user();
        $host = $device->wled_host;
        if (! $host) {
            return response()->json(['modes' => null]);
        }

        // Short cache: the Pi refreshes on knob turns; don't hammer the board (one appliance).
        $modes = Cache::remember("modes:{$device->id}", 3, function () use ($host) {
            return $this->resolveModes($host);
        });

        return response()->json(['modes' => $modes]);
    }

    /** @return list<string>|null */
    private function resolveModes(string $host): ?array
    {
        $base = 'http://'.$host;
        try {
            $cycleResp = Http::timeout(4)->get("{$base}/npcycle.json");
            $presetResp = Http::timeout(4)->get("{$base}/presets.json");
        } catch (\Throwable $e) {
            return null;
        }
        if (! $cycleResp->ok() || ! $presetResp->ok()) {
            return null;
        }

        $cycle = $cycleResp->json();
        if (! is_array($cycle) || ! isset($cycle['cycle']) || ! is_array($cycle['cycle'])) {
            return null;
        }

        // WLED reserves blank preset slots (preset 0, deleted ids) as whitespace runs, so
        // /presets.json is NOT strictly valid JSON once any preset is saved ({<spaces>,"10":…}).
        // Strip the blank-slot artifacts before decoding.
        $clean = preg_replace(['/\{\s*,/', '/,\s*,/', '/,\s*\}/'], ['{', ',', '}'], $presetResp->body());
        $presets = json_decode($clean, true);
        if (! is_array($presets)) {
            return null;
        }

        $names = array_map(
            fn ($id) => $presets[$id]['n'] ?? ('Look '.$id),
            $cycle['cycle'],
        );
        if (($cycle['lyrics'] ?? true) !== false) {
            $names[] = 'Lyrics';
        }

        return array_values($names);
    }
}
