<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminAccounts;
use App\Support\AdminInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AdminAccountController
{
    public function index(): Response
    {
        return Inertia::render('admin/accounts/index', [
            'accounts' => User::query()->orderBy('name')->orderBy('id')->paginate(25, ['id', 'name', 'phone', 'is_active']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounts/form', ['mode' => 'create']);
    }

    public function store(Request $request, AdminAccounts $accounts): RedirectResponse
    {
        $password = AdminInput::password($request->all());
        $accounts->forAdmin($this->actor($request), function () use ($request, $password): void {
            User::query()->create([...AdminInput::details($request->only('name', 'phone')), 'password' => $password]);
        });

        return $this->backToList('Akun admin dibuat.');
    }

    public function edit(User $account): Response
    {
        return Inertia::render('admin/accounts/form', [
            'mode' => 'edit',
            'account' => $account->only('id', 'name', 'phone'),
        ]);
    }

    public function update(Request $request, User $account, AdminAccounts $accounts): RedirectResponse
    {
        $actor = $this->actor($request);
        $credentials = $request->only('password', 'password_confirmation');
        $changePassword = array_filter($credentials, static fn ($value): bool => $value !== null && $value !== '') !== [];
        if ($changePassword && $account->is($actor)) {
            throw ValidationException::withMessages(['password' => 'Penggantian kata sandi ini berlaku untuk akun admin lain.']);
        }

        $password = $changePassword ? AdminInput::password($credentials) : null;
        $accounts->forAdmin($actor, function () use ($request, $account, $accounts, $password): void {
            $account->refresh();
            $account->fill(AdminInput::details($request->only('name', 'phone'), $account));
            if ($password !== null) {
                $accounts->resetPassword($account, $password);
            } else {
                $account->save();
            }
        });

        $message = $changePassword
            ? 'Akun diperbarui. Sesi akun tersebut diakhiri karena kata sandi berubah.'
            : 'Akun diperbarui.';

        return $this->backToList($message, $request->integer('page', 1));
    }

    public function status(Request $request, User $account, AdminAccounts $accounts): RedirectResponse
    {
        $request->validate(['is_active' => ['required', 'boolean']], [
            'is_active.required' => 'Pilih status akun.',
            'is_active.boolean' => 'Status akun tidak valid.',
        ]);

        $active = $request->boolean('is_active');
        $accounts->setActive($this->actor($request), $account, $active);

        return $this->backToList($active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.', $request->integer('page', 1));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function backToList(string $message, int $page = 1): RedirectResponse
    {
        return to_route('admin.accounts.index', $page > 1 ? ['page' => $page] : [])->with('status', $message);
    }
}
