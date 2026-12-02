<?php

namespace App\Enums;

/**
 * Role tampilan CMS. Role akun di backend MEIDAC dipetakan ke salah satu role ini.
 *
 * Mengikuti file "role persiapan": fokus tahap ini Front Office & Poli MCU.
 * Super User menggantikan "Admin Klinik" dan dapat membuka semua menu.
 */
enum StaffRole: string
{
    case SuperUser = 'super_user';
    case FrontOffice = 'front_office';
    case PoliMcu = 'poli_mcu';

    /**
     * Role akun backend → role tampilan.
     *
     * @var array<string, self>
     */
    private const BACKEND_ROLES = [
        'SUPER_ADMIN' => self::SuperUser,
        'MANAGEMENT' => self::SuperUser,
        'REGISTRATION' => self::FrontOffice,
        'FINANCE' => self::FrontOffice,
        'DOCTOR' => self::PoliMcu,
    ];

    /**
     * Menerima role berupa teks ("REGISTRATION") maupun objek ({"name": "REGISTRATION"}),
     * karena bentuk respons login backend belum dicontohkan di OpenAPI.
     */
    public static function fromBackendRole(mixed $role): ?self
    {
        if (is_array($role)) {
            $role = $role['code'] ?? $role['name'] ?? $role['value'] ?? null;
        }

        return is_string($role) ? (self::BACKEND_ROLES[strtoupper(trim($role))] ?? null) : null;
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperUser => 'Super User',
            self::FrontOffice => 'Front Office',
            self::PoliMcu => 'Poli MCU',
        };
    }

    /**
     * Nama route halaman awal setelah login.
     */
    public function homeRoute(): string
    {
        return match ($this) {
            self::SuperUser => 'cms.dashboard',
            self::FrontOffice => 'cms.front-office.home',
            self::PoliMcu => 'cms.poli-mcu.home',
        };
    }

    /**
     * Apakah role ini boleh membuka area milik role lain. Super User boleh semuanya.
     */
    public function canAccess(self $area): bool
    {
        return $this === self::SuperUser || $this === $area;
    }
}
