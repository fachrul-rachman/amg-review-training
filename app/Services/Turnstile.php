<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

final class Turnstile
{
    public const RETRY_MESSAGE = 'Verifikasi keamanan gagal. Jawaban Anda masih ada. Silakan coba lagi.';

    private const TEST_SITE_KEYS = [
        '1x00000000000000000000AA',
        '3x00000000000000000000FF',
    ];

    private const TEST_SECRET = '1x0000000000000000000000000000000AA';

    private const DUMMY_TOKEN = 'XXXX.DUMMY.TOKEN.XXXX';

    /** @return array{site_key: string, action: string}|null */
    public function clientSettings(): ?array
    {
        $siteKey = config('services.turnstile.site_key');
        $secret = config('services.turnstile.secret');
        $hostname = config('services.turnstile.hostname');
        $action = config('services.turnstile.action');
        if (! is_string($siteKey) || $siteKey === '' || ! is_string($secret) || $secret === ''
            || ! is_string($hostname) || $hostname === '' || ! is_string($action) || ! preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $action)) {
            return null;
        }

        if (! $this->usesDummyKeys() && (preg_match('/^[123]x0{20,}[A-Z]{2}$/D', $siteKey)
            || preg_match('/^[123]x0{20,}[A-Z]{2}$/D', $secret))) {
            return null;
        }

        return ['site_key' => $siteKey, 'action' => $action];
    }

    public function verifies(#[SensitiveParameter] string $token): bool
    {
        if ($this->clientSettings() === null) {
            return false;
        }

        try {
            $response = Http::asForm()->connectTimeout(2)->timeout(5)
                ->withoutRedirecting()->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('services.turnstile.secret'),
                    'response' => $token,
                ]);
        } catch (ConnectionException) {
            return false;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            return false;
        }
        if ($this->usesDummyKeys()) {
            // The public test endpoint always returns example.com and omits action.
            return $token === self::DUMMY_TOKEN
                && $response->json('hostname') === 'example.com'
                && $response->json('action') === null;
        }

        return $response->json('hostname') === config('services.turnstile.hostname')
            && $response->json('action') === config('services.turnstile.action');
    }

    public function digest(#[SensitiveParameter] string $token): ?string
    {
        // The official local widget emits the same dummy token for every review.
        return $this->usesDummyKeys() && $token === self::DUMMY_TOKEN ? null : hash('sha256', $token);
    }

    private function usesDummyKeys(): bool
    {
        return app()->environment('local', 'testing')
            && in_array(config('services.turnstile.site_key'), self::TEST_SITE_KEYS, true)
            && config('services.turnstile.secret') === self::TEST_SECRET;
    }
}
