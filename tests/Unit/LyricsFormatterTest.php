<?php

use App\Recognition\LyricsFormatter;

beforeEach(fn () => $this->fmt = new LyricsFormatter);

it('strips LRC timestamps to plain lines', function () {
    $raw = "[00:05.86] Oh, yeah\n[00:09.88] \n[00:44.26] There's a red house";
    expect($this->fmt->toLines($raw, 'lrclib'))
        ->toBe(['Oh, yeah', '', "There's a red house"]);
});

it('joins netease JSON credit lines via their tx fragments', function () {
    $raw = '{"t":0,"c":[{"tx":"作词: "},{"tx":"Kurt Cobain"},{"tx":"/"},{"tx":"Dave Grohl"}]}';
    expect($this->fmt->toLines($raw, 'netease_yrc'))
        ->toBe(['作词: Kurt Cobain/Dave Grohl']);
});

it('drops YRC line + per-word timing tags, keeping the words', function () {
    $raw = '[34510,2370](34510,540,0)Load (35050,420,0)up (35470,420,0)on (35890,990,0)guns';
    expect($this->fmt->toLines($raw, 'netease_yrc'))
        ->toBe(['Load up on guns']);
});

it('preserves interior gaps but trims trailing blanks', function () {
    expect($this->fmt->toLines("a\n\nb\n\n", 'lrclib'))->toBe(['a', '', 'b']);
});
