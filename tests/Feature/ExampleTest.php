<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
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

test('uses forwarded HTTPS and client addresses only from the configured proxy', function () {
    config(['trustedproxy.proxies' => '192.0.2.10']);
    Route::get('/test-proxy', fn (Request $request) => [
        'https' => $request->isSecure(),
        'ip' => $request->ip(),
    ]);
    $headers = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '198.51.100.20'];

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
        ->get('http://example.test/test-proxy', $headers)
        ->assertExactJson(['https' => true, 'ip' => '198.51.100.20']);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
        ->get('http://example.test/test-proxy', $headers)
        ->assertExactJson(['https' => false, 'ip' => '192.0.2.11']);
});
