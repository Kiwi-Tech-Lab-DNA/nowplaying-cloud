<?php

use App\Recognition\CloudinaryUrlBuilder;

describe('CloudinaryUrlBuilder', function () {
    beforeEach(fn () => $this->b = new CloudinaryUrlBuilder(
        cloudName: 'kiwi',
        cardTransform: 'w_480,c_fill,f_auto,q_auto',
        tileTransform: 'w_160,c_fill,f_auto,q_auto',
    ));

    it('builds a card-sized fetch URL', function () {
        expect($this->b->build('http://art/hi.jpg', CloudinaryUrlBuilder::CARD))
            ->toBe('https://res.cloudinary.com/kiwi/image/fetch/w_480,c_fill,f_auto,q_auto/http://art/hi.jpg');
    });

    it('builds a tile-sized fetch URL', function () {
        expect($this->b->build('http://art/hi.jpg', CloudinaryUrlBuilder::TILE))
            ->toBe('https://res.cloudinary.com/kiwi/image/fetch/w_160,c_fill,f_auto,q_auto/http://art/hi.jpg');
    });

    it('returns null for a null or empty source', function () {
        expect($this->b->build(null))->toBeNull()
            ->and($this->b->build(''))->toBeNull();
    });

    it('returns null when no cloud name is configured', function () {
        $b = new CloudinaryUrlBuilder(null, 'card', 'tile');
        expect($b->build('http://art/hi.jpg'))->toBeNull();
    });
});
