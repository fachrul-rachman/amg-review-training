<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use SensitiveParameter;

final class AdminInput
{
    public static function phone(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 50 || ! preg_match('/^[+0-9 ().-]+$/D', $value)) {
            return null;
        }

        $phone = str_replace([' ', '(', ')', '.', '-'], '', $value);
        if (str_starts_with($phone, '0')) {
            $phone = '+62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '62')) {
            $phone = '+'.$phone;
        }

        if (str_starts_with($phone, '+620')) {
            return null;
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone) ? $phone : null;
    }

    /** @param array<string, mixed> $input
     * @return array{name: string, phone: string}
     */
    public static function details(array $input, ?User $account = null): array
    {
        $phoneRule = Rule::unique('users', 'phone');
        if ($account !== null) {
            $phoneRule->ignore($account);
        }

        $name = $input['name'] ?? null;
        $details = [
            'name' => is_string($name) ? trim($name) : '',
            'phone' => self::phone($input['phone'] ?? null) ?? '',
        ];

        Validator::make($details, [
            'name' => ['required', 'max:150'],
            'phone' => ['required', $phoneRule],
        ], [
            'name.required' => 'Masukkan nama admin.',
            'name.max' => 'Nama admin maksimal 150 karakter.',
            'phone.required' => 'Masukkan nomor telepon yang valid, misalnya 081234567890 atau +6281234567890.',
            'phone.unique' => 'Nomor telepon sudah dipakai akun lain.',
        ])->validate();

        return $details;
    }

    /** @param array<string, mixed> $input */
    public static function password(#[SensitiveParameter] array $input): string
    {
        $values = Validator::make($input, [
            'password' => ['bail', 'required', 'string', 'min:12', 'max:128', 'confirmed'],
        ], [
            'password.required' => 'Masukkan kata sandi.',
            'password.string' => 'Kata sandi harus berupa teks.',
            'password.min' => 'Kata sandi minimal 12 karakter.',
            'password.max' => 'Kata sandi maksimal 128 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi belum cocok.',
        ])->validate();

        return $values['password'];
    }
}
