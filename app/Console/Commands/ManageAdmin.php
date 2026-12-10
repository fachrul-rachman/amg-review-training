<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AdminAccounts;
use App\Support\AdminInput;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class ManageAdmin extends Command
{
    protected $signature = 'amg:admin {action : bootstrap or recover}';

    protected $description = 'Create the first administrator or reset the sole active administrator password';

    public function handle(AdminAccounts $accounts): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['bootstrap', 'recover'], true)) {
            $this->error('Pilih tindakan bootstrap atau recover.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Jalankan perintah ini dari terminal interaktif.');

            return self::FAILURE;
        }

        if ($reason = $this->unavailable($action)) {
            $this->error($reason);

            return self::FAILURE;
        }

        try {
            $details = $action === 'bootstrap' ? AdminInput::details([
                'name' => $this->ask('Nama admin'),
                'phone' => $this->ask('Nomor telepon'),
            ]) : [];

            $password = AdminInput::password([
                'password' => $this->secret('Kata sandi', false),
                'password_confirmation' => $this->secret('Konfirmasi kata sandi', false),
            ]);

            $accounts->locked(function () use ($action, $details, $password, $accounts): void {
                if ($reason = $this->unavailable($action)) {
                    throw ValidationException::withMessages(['action' => $reason]);
                }

                if ($action === 'bootstrap') {
                    User::query()->create([...$details, 'password' => $password]);
                } else {
                    $admin = User::query()->where('is_active', true)->sole();
                    $accounts->resetPassword($admin, $password);
                }
            });
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->info($action === 'bootstrap' ? 'Admin pertama dibuat.' : 'Kata sandi dipulihkan dan sesi lama diakhiri.');

        return self::SUCCESS;
    }

    private function unavailable(string $action): ?string
    {
        if ($action === 'bootstrap' && User::query()->exists()) {
            return 'Akun admin sudah ada.';
        }

        if ($action === 'recover' && User::query()->where('is_active', true)->count() !== 1) {
            return 'Pemulihan ini hanya tersedia jika ada tepat satu admin aktif.';
        }

        return null;
    }
}
