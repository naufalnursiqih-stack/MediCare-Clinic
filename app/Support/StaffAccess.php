<?php

namespace App\Support;

use App\Enums\McuStation;
use App\Enums\StaffRole;
use App\Enums\UnitPosition;

/**
 * Role tampilan & unit petugas CMS yang sedang login, dari akun backend MEIDAC.
 *
 * Satu akun = satu unit (unitCode): NURSE → nakes unit itu; DOCTOR dengan unit penunjang yang dibaca dokter
 * (LAB, RAD, EKG, TRD, SPR, AUD) → dokter pembaca unit itu. DOCTOR tanpa unit atau POLI_MCU/POLI_UMUM tetap Poli MCU.
 * Super User boleh membuka semua unit.
 */
class StaffAccess
{
    /** Akun yang terakhir dibaca; dibaca ulang bila akun di session berganti (mis. login/logout). */
    private ?string $resolvedFor = null;

    private ?StaffRole $role = null;

    private ?UnitPosition $position = null;

    private ?McuStation $station = null;

    public function __construct(private readonly ApiSession $session) {}

    public function role(): ?StaffRole
    {
        return $this->resolve()->role;
    }

    public function position(): ?UnitPosition
    {
        return $this->resolve()->position;
    }

    /**
     * Unit penunjang yang boleh dikerjakan. Super User: semua unit.
     *
     * @return array<int, McuStation>
     */
    public function stations(): array
    {
        $this->resolve();

        if ($this->role === StaffRole::SuperUser) {
            return McuStation::supportUnits();
        }

        return $this->station ? [$this->station] : [];
    }

    public function canWorkAs(UnitPosition $position): bool
    {
        $this->resolve();

        return $this->role === StaffRole::SuperUser || ($this->position === $position && $this->station !== null);
    }

    /**
     * Boleh mengerjakan stasiun ini sebagai nakes / dokter pembaca.
     */
    public function canHandle(McuStation $station, UnitPosition $position): bool
    {
        if ($position === UnitPosition::Doctor && ! $station->isReadByDoctor()) {
            return false;
        }

        return $this->canWorkAs($position) && in_array($station, $this->stations(), true);
    }

    /**
     * Data untuk sidebar & halaman.
     *
     * @return array{position: string|null, stations: array<int, string>, canNurse: bool, canRead: bool}
     */
    public function toArray(): array
    {
        return [
            'position' => $this->position()?->value,
            'stations' => array_map(fn (McuStation $station) => $station->value, $this->stations()),
            'canNurse' => $this->canWorkAs(UnitPosition::Nurse),
            'canRead' => $this->canWorkAs(UnitPosition::Doctor),
        ];
    }

    private function resolve(): self
    {
        $user = $this->session->user('cms') ?? [];
        $key = json_encode([$user['email'] ?? null, $user['role'] ?? null, $user['unitCode'] ?? null]);

        if ($this->resolvedFor === $key) {
            return $this;
        }

        $this->resolvedFor = $key;
        $baseRole = StaffRole::fromBackendRole($user['role'] ?? null);
        $unitCode = $user['unitCode'] ?? null;
        $station = is_string($unitCode) ? McuStation::tryFrom(strtoupper(trim($unitCode))) : null;
        $station = $station === McuStation::Physical ? null : $station;

        [$this->role, $this->position, $this->station] = match (true) {
            $baseRole === StaffRole::UnitNurse => [StaffRole::UnitNurse, UnitPosition::Nurse, $station],
            $baseRole === StaffRole::PoliMcu && $station?->isReadByDoctor() === true => [StaffRole::ReadingDoctor, UnitPosition::Doctor, $station],
            default => [$baseRole, null, null],
        };

        return $this;
    }
}
