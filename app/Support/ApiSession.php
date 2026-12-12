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
    /**
     * Data akun yang disimpan di session dan dikirim ke tampilan. Field lain dari respons login
     * (mis. token tambahan) tidak disimpan.
     */
    public const USER_FIELDS = ['id', 'name', 'fullName', 'email', 'role', 'unitCode', 'unitName', 'medicalRecordNumber'];

    /**
     * @param  array<string, mixed>  $user
     */
    public function login(string $guard, string $token, array $user): void
    {
        session()->regenerate();
        session()->put("meidac.{$guard}", ['token' => $token, 'user' => self::onlyUserFields($user), 'checkedAt' => now()->getTimestamp()]);
    }

    /**
     * Keluar dari satu guard. Bila tidak ada guard lain yang masih login, seluruh session dibersihkan;
     * bila masih ada, ID session dan token CSRF tetap diperbarui (penting untuk komputer bersama di FO).
     */
    public function logout(string $guard): void
    {
        session()->forget("meidac.{$guard}");

        $otherStillLoggedIn = collect(self::GUARDS)->contains(fn (string $other) => $other !== $guard && $this->check($other));

        if ($otherStillLoggedIn) {
            session()->regenerate();
            session()->regenerateToken();
        } else {
            session()->invalidate();
        }
    }

    /**
     * Kapan akun terakhir dicek ulang ke backend (role & status aktif).
     */
    public function checkedAt(string $guard): int
    {
        return (int) session()->get("meidac.{$guard}.checkedAt", 0);
    }

    public function markChecked(string $guard): void
    {
        if ($this->check($guard)) {
            session()->put("meidac.{$guard}.checkedAt", now()->getTimestamp());
        }
    }

    /**
     * @param  array<string, mixed>  $user
     * @return array<string, mixed>
     */
    public static function onlyUserFields(array $user): array
    {
        $role = $user['role'] ?? null;

        if (is_array($role)) {
            $user['role'] = $role['code'] ?? $role['name'] ?? $role['value'] ?? null;
        }

        return array_intersect_key($user, array_flip(self::USER_FIELDS));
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
            session()->put("meidac.{$guard}.user", self::onlyUserFields($user));
        }
    }
}
