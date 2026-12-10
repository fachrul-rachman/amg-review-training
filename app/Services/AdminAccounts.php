<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class AdminAccounts
{
    public function locked(Closure $change): void
    {
        DB::transaction(function () use ($change): void {
            // Also serializes initial bootstrap when the users table is empty.
            DB::select('select pg_advisory_xact_lock(?)', [731416001]);
            $change();
        });
    }

    public function forAdmin(User $actor, Closure $change): void
    {
        $this->locked(function () use ($actor, $change): void {
            $current = User::query()->findOrFail($actor->id);
            abort_unless($current->is_active && $current->auth_version === $actor->auth_version, 403, 'Sesi admin sudah berakhir.');
            $change();
        });
    }

    public function setActive(User $actor, User $account, bool $active): void
    {
        $this->forAdmin($actor, function () use ($actor, $account, $active): void {
            $account->refresh();
            if ($account->is_active === $active) {
                return;
            }

            if (! $active && $account->is($actor)) {
                throw ValidationException::withMessages(['is_active' => 'Anda tidak dapat menonaktifkan akun sendiri.']);
            }
            if (! $active && User::query()->where('is_active', true)->count() <= 1) {
                throw ValidationException::withMessages(['is_active' => 'Minimal satu admin harus tetap aktif.']);
            }

            $account->is_active = $active;
            if ($active) {
                $account->save();
            } else {
                $this->revokeSessions($account);
            }
        });
    }

    public function resetPassword(User $account, #[SensitiveParameter] string $password): void
    {
        $account->password = $password;
        $this->revokeSessions($account);
    }

    private function revokeSessions(User $account): void
    {
        $account->auth_version++;
        $account->save();
        DB::table('sessions')->where('user_id', $account->id)->delete();
    }
}
