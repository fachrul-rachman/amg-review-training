<?php

use Inertia\Testing\AssertableInertia;

test('serves the Indonesian review landing page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('lang="id"', escape: false)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('welcome'));
});

test('exposes a health check', function () {
    $this->get('/up')->assertOk();
});
