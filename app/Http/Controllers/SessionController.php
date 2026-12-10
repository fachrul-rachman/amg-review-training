<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class SessionController
{
    public function store(Request $request): RedirectResponse
    {
        $phone = AdminInput::phone($request->input('phone'));
        $password = $request->input('password');
        $ipKey = 'admin-login:ip:'.hash('sha256', (string) $request->ip());
        $key = $ipKey.':'.hash('sha256', $phone ?? 'invalid');
        if (RateLimiter::tooManyAttempts($key, (int) config('auth.login_rate_limit'))
            || RateLimiter::tooManyAttempts($ipKey, 30)) {
            throw ValidationException::withMessages(['phone' => 'Terlalu banyak percobaan masuk. Coba lagi sebentar.']);
        }

        $authenticated = $phone !== null && is_string($password) && $password !== '' && mb_strlen($password) <= 128
            && DB::transaction(fn (): bool => Auth::attempt([
                'phone' => $phone,
                'password' => $password,
                'is_active' => true,
                static fn (Builder $query) => $query->lockForUpdate(),
            ]));

        if (! $authenticated) {
            RateLimiter::hit($key);
            RateLimiter::hit($ipKey);

            throw ValidationException::withMessages(['phone' => 'Nomor telepon atau kata sandi salah.']);
        }

        RateLimiter::clear($key);
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);
        $request->session()->regenerate();
        $request->session()->put('admin_auth_version', $admin->auth_version);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
