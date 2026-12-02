<?php

namespace App\Support;

/**
 * Menyimpan token Bearer dan profil singkat hasil login ke backend MEIDAC.
 *
 * Token disimpan di session server (bukan di browser), sehingga tidak bisa
 * dibaca JavaScript. Ada dua guard terpisah:
 *  - `patient` : akun pasien Portal Pasien
 *  - `cms`     : akun petugas klinik
 */
class ApiSession
{
    public const GUARDS = ['patient', 'cms'];

    /**
     * @param  array<string, mixed>  $user
     */
    public function login(string $guard, string $token, array $user): void
    {
        session()->regenerate();
        session()->put("meidac.{$guard}", ['token' => $token, 'user' => $user]);
    }

    public function logout(string $guard): void
    {
        session()->forget("meidac.{$guard}");
    }

    public function check(string $guard): bool
    {
        return $this->token($guard) !== null;
    }

    public function token(string $guard): ?string
    {
        return session()->get("meidac.{$guard}.token");
    }

    /**
     * @return array<string, mixed>|null
     */
    public function user(string $guard): ?array
    {
        return session()->get("meidac.{$guard}.user");
    }

    /**
     * Nama pengguna yang login, untuk dicatat sebagai pengisi data.
     */
    public function name(string $guard): ?string
    {
        $user = $this->user($guard) ?? [];

        return $user['name'] ?? $user['fullName'] ?? $user['email'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $user
     */
    public function updateUser(string $guard, array $user): void
    {
        if ($this->check($guard)) {
            session()->put("meidac.{$guard}.user", $user);
        }
    }
}
