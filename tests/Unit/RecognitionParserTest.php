<?php

use App\Recognition\RecognitionParser;

/**
 * Ported from the appliance oracle `../nowplaying/test_recognizer.py`
 * (test_extract_* cases). The fixture is the same real Shazam slice.
 */
function readFixture(string $name): array
{
    return json_decode(file_get_contents(base_path("tests/fixtures/$name")), true);
}

describe('RecognitionParser', function () {
    beforeEach(fn () => $this->parser = new RecognitionParser);

    it('pulls title, artist, album, year, offset and apple id', function () {
        $track = $this->parser->parse(readFixture('recognized.json'));

        expect($track)->not->toBeNull()
            ->and($track->title)->toBe('Get Lucky')
            ->and($track->artist)->toBe('Daft Punk')
            ->and($track->album)->toBe('Random Access Memories')
            ->and($track->year)->toBe('2013')
            ->and($track->appleId)->toBe('697194953')   // coerced to string
            ->and($track->offset)->toBe(42.5)
            ->and($track->coverSourceUrl)->toBe('http://art/hi.jpg')  // prefers hq
            ->and($track->matched())->toBeTrue()
            ->and($track->trackId())->toBe('697194953');
    });

    it('returns null offset when matches are absent', function () {
        $track = $this->parser->parse(['track' => ['title' => 'X', 'subtitle' => 'Y']]);

        expect($track->offset)->toBeNull()
            ->and($track->title)->toBe('X');
    });

    it('returns null when there is no track', function () {
        expect($this->parser->parse([]))->toBeNull()
            ->and($this->parser->parse(null))->toBeNull()
            ->and($this->parser->parse(readFixture('no_match.json')))->toBeNull();
    });

    it('falls back to a synthetic track id when apple id is missing', function () {
        $track = $this->parser->parse([
            'track' => ['title' => 'Today', 'subtitle' => 'The Smashing Pumpkins'],
        ]);

        expect($track->appleId)->toBeNull()
            ->and($track->trackId())->toStartWith('syn_')
            ->and($track->matched())->toBeTrue();
    });

    it('parses a real songrec capture (Smells Like Teen Spirit)', function () {
        $track = $this->parser->parse(readFixture('today-recognized.json'));

        expect($track->title)->toBe('Smells Like Teen Spirit')
            ->and($track->artist)->toBe('Nirvana')
            ->and($track->album)->toBe('Nevermind')
            ->and($track->year)->toBe('1991')
            ->and($track->appleId)->toBe('1440783625')
            ->and($track->offset)->toBeGreaterThan(39.0)
            ->and($track->coverSourceUrl)->toContain('mzstatic.com');
    })->skip(! file_exists(__DIR__.'/../fixtures/today-recognized.json'), 'no captured fixture');

    it('prefers coverart when coverarthq is absent', function () {
        $track = $this->parser->parse([
            'track' => ['title' => 'T', 'images' => ['coverart' => 'http://lo']],
        ]);

        expect($track->coverSourceUrl)->toBe('http://lo');
    });
});
