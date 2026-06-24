<?php

use App\Recognition\StateDeriver;
use Illuminate\Support\Carbon;

/**
 * Table-tests the four branches (design §4). Oracle: `../nowplaying/np_idle.py`
 * (the miss-run rule) + the new freshness timeout.
 */
describe('StateDeriver', function () {
    beforeEach(function () {
        $this->d = new StateDeriver;
        $this->now = Carbon::parse('2026-06-24 12:00:00');
        $this->track = ['title' => 'T', 'artist' => 'A', 'offset' => 10];
    });

    it('is setup when the device never matched', function () {
        expect($this->d->derive(null, null, 0, $this->now, 90, 3))->toBe('setup')
            // even after misses, a device that never matched is still onboarding
            ->and($this->d->derive(null, $this->now, 5, $this->now, 90, 3))->toBe('setup');
    });

    it('is playing on a fresh match within T and under the miss cap', function () {
        $lastIngest = $this->now->copy()->subSeconds(10);
        expect($this->d->derive($this->track, $lastIngest, 0, $this->now, 90, 3))->toBe('playing');
    });

    it('folds to idle once the freshness timeout T passes', function () {
        $stale = $this->now->copy()->subSeconds(91); // > T (90)
        expect($this->d->derive($this->track, $stale, 0, $this->now, 90, 3))->toBe('idle');
    });

    it('is idle after a run of misses reaches IDLE_AFTER', function () {
        $lastIngest = $this->now->copy()->subSeconds(5);
        expect($this->d->derive($this->track, $lastIngest, 3, $this->now, 90, 3))->toBe('idle')
            ->and($this->d->derive($this->track, $lastIngest, 2, $this->now, 90, 3))->toBe('playing');
    });
});
