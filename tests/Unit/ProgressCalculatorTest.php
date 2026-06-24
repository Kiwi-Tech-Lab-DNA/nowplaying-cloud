<?php

use App\Recognition\ProgressCalculator;

/** Ported verbatim from `../nowplaying/test_np_progress.py` (live_position / clamp_duration). */
describe('ProgressCalculator', function () {
    beforeEach(fn () => $this->p = new ProgressCalculator);

    it('live position advances and caps', function () {
        expect($this->p->livePosition(10, 200, 5))->toBe(15.0)        // offset + elapsed
            ->and($this->p->livePosition(195, 200, 30))->toBe(200.0)  // capped at duration
            ->and($this->p->livePosition(0, 200, -1))->toBe(0.0);     // never negative
    });

    it('does not cap when duration is unknown', function () {
        expect($this->p->livePosition(10, null, 5))->toBe(15.0);
    });

    it('clamps valid durations to whole seconds', function () {
        expect($this->p->clampDuration(225000))->toBe(225)   // 3:45
            ->and($this->p->clampDuration(30000))->toBe(30)   // lower bound inclusive
            ->and($this->p->clampDuration(900000))->toBe(900); // upper bound inclusive
    });

    it('rejects implausible durations', function () {
        expect($this->p->clampDuration(10000))->toBeNull()      // too short
            ->and($this->p->clampDuration(1_000_000))->toBeNull() // too long
            ->and($this->p->clampDuration(null))->toBeNull()
            ->and($this->p->clampDuration('nope'))->toBeNull();
    });
});
