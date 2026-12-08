<?php

namespace App\Enums;

/**
 * Role tampilan CMS. Role akun di backend MEIDAC dipetakan ke salah satu role ini.
 *
 * Mengikuti file "role persiapan": Front Office, Poli MCU, dan Finance Klinik.
 * Super User menggantikan "Admin Klinik" dan dapat membuka semua menu.
 * Manajemen Klinik sementara masih dipetakan ke Super User.
 * Petugas unit penunjang (EKG, Treadmill, Spirometri, Audiometri, Radiologi, Visus, Lab) memakai
 * role Nakes Penunjang (akun NURSE) atau Dokter Pembaca (akun DOCTOR ber-unitCode); unitnya dari unitCode akun (lihat StaffAccess).
 */
enum StaffRole: string
{
    case SuperUser = 'super_user';
    case FrontOffice = 'front_office';
    case PoliMcu = 'poli_mcu';
    case Finance = 'finance';
    case UnitNurse = 'nakes_penunjang';
    case ReadingDoctor = 'dokter_pembaca';

    /**
     * Role akun backend → role tampilan.
     *
     * @var array<string, self>
     */
    private const BACKEND_ROLES = [
        'SUPER_ADMIN' => self::SuperUser,
        'MANAGEMENT' => self::SuperUser,
        'REGISTRATION' => self::FrontOffice,
        'FINANCE' => self::Finance,
        'DOCTOR' => self::PoliMcu,
        'NURSE' => self::UnitNurse,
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
            self::Finance => 'Finance Klinik',
            self::UnitNurse => 'Nakes Penunjang',
            self::ReadingDoctor => 'Dokter Pembaca',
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
            self::Finance => 'cms.finance.home',
            self::UnitNurse => 'cms.units.nurse',
            self::ReadingDoctor => 'cms.units.reading',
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
