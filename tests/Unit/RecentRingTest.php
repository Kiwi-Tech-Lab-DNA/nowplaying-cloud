<?php

use App\Recognition\RecentRing;

/** Ported from `../nowplaying/test_np_idle.py` (remember / dedup / heard / cap / mosaic). */
function ringInfo(string $title, string $artist = 'A'): array
{
    return ['title' => $title, 'artist' => $artist];
}

function ringAlb(string $title, string $album, string $artist = 'A'): array
{
    return ['title' => $title, 'artist' => $artist, 'album' => $album];
}

/** @return string[] titles of the ring, newest-first */
function ringTitles(array $recent): array
{
    return array_map(fn ($e) => $e['info']['title'], $recent);
}

describe('RecentRing', function () {
    beforeEach(fn () => $this->r = new RecentRing);

    it('appends newest-first', function () {
        $recent = [];
        $recent = $this->r->remember($recent, ringInfo('One'), 'art');
        $recent = $this->r->remember($recent, ringInfo('Two'), 'art');
        expect(ringTitles($recent))->toBe(['Two', 'One']);
    });

    it('skips missing info or art', function () {
        $recent = [];
        $recent = $this->r->remember($recent, null, 'art');     // no info
        $recent = $this->r->remember($recent, ringInfo('X'), null); // no cover
        expect($recent)->toBe([]);
    });

    it('dedupes a consecutive same track', function () {
        $recent = [];
        $recent = $this->r->remember($recent, ringInfo('Loop', 'B'), 'art');
        $recent = $this->r->remember($recent, ringInfo('Loop', 'B'), 'art');
        expect($recent)->toHaveCount(1);
    });

    it('moves a returning track to the top without duplicating', function () {
        $recent = [];
        foreach (['A', 'B', 'A'] as $t) {
            $recent = $this->r->remember($recent, ringInfo($t), 'art');
        }
        expect(ringTitles($recent))->toBe(['A', 'B']);
    });

    it('collapses tracks off one album to a single first-seen tile', function () {
        $recent = [];
        $recent = $this->r->remember($recent, ringAlb('Track 1', 'Kind of Blue'), 'art');
        $recent = $this->r->remember($recent, ringAlb('Track 2', 'Kind of Blue'), 'art');
        expect($recent)->toHaveCount(1)
            ->and($recent[0]['info']['title'])->toBe('Track 1'); // stable cover
    });

    it('moves a returning album to the top, one tile per album', function () {
        $recent = [];
        $recent = $this->r->remember($recent, ringAlb('a1', 'X'), 'art');
        $recent = $this->r->remember($recent, ringAlb('b1', 'Y'), 'art');
        $recent = $this->r->remember($recent, ringAlb('a2', 'X'), 'art');
        expect(array_map(fn ($e) => $e['info']['album'], $recent))->toBe(['X', 'Y']);
    });

    it('tiles singles without an album separately', function () {
        $recent = [];
        $recent = $this->r->remember($recent, ringInfo('Single 1'), 'art');
        $recent = $this->r->remember($recent, ringInfo('Single 2'), 'art');
        expect($recent)->toHaveCount(2);
    });

    it('accumulates heard tracks per album, once each', function () {
        $recent = [];
        $recent = $this->r->remember($recent, ringAlb('Track 1', 'Kind of Blue'), 'art');
        $recent = $this->r->remember($recent, ringAlb('Track 2', 'Kind of Blue'), 'art');
        $recent = $this->r->remember($recent, ringAlb('Track 1', 'Kind of Blue'), 'art'); // re-heard
        expect(array_map(fn ($h) => $h['title'], $recent[0]['info']['heard']))
            ->toBe(['Track 1', 'Track 2']);
    });

    it('dedupes heard by apple id', function () {
        $recent = [];
        $a = ['title' => 'T', 'artist' => 'A', 'album' => 'Alb', 'apple_id' => '111'];
        $b = ['title' => 'T (Remastered)', 'artist' => 'A', 'album' => 'Alb', 'apple_id' => '111'];
        $recent = $this->r->remember($recent, $a, 'art');
        $recent = $this->r->remember($recent, $b, 'art');
        expect($recent[0]['info']['heard'])->toHaveCount(1);
    });

    it('caps to the requested cap, keeping newest', function () {
        $recent = [];
        for ($n = 0; $n < 20; $n++) {
            $recent = $this->r->remember($recent, ringInfo("t$n"), 'art', cap: 9);
        }
        expect($recent)->toHaveCount(9)
            ->and($recent[0]['info']['title'])->toBe('t19')
            ->and($recent[8]['info']['title'])->toBe('t11');
    });

    it('defaults the cap to RECENT_MAX', function () {
        $recent = [];
        for ($n = 0; $n < RecentRing::RECENT_MAX + 5; $n++) {
            $recent = $this->r->remember($recent, ringInfo("t$n"), 'art');
        }
        expect($recent)->toHaveCount(RecentRing::RECENT_MAX);
    });

    it('drops the now-playing top tile from the mosaic', function () {
        $recent = [
            ['info' => ringAlb('T1', 'Alb1'), 'art' => 'art1'],
            ['info' => ringAlb('T2', 'Alb2'), 'art' => 'art2'],
        ];
        expect($this->r->mosaicEntries($recent))->toHaveCount(2)
            ->and($this->r->mosaicEntries($recent, ringAlb('T1', 'Alb1')))->toHaveCount(1)
            ->and($this->r->mosaicEntries($recent, ringAlb('T1', 'Alb1'))[0]['info']['title'])->toBe('T2')
            // keeps all when the now-track isn't the newest tile
            ->and($this->r->mosaicEntries($recent, ringAlb('T2', 'Alb2')))->toHaveCount(2);
    });
});
