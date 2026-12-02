<?php

namespace App\Services\Meidac;

use App\Support\ApiSession;
use App\Support\PatientSnapshot;

/**
 * Profil lengkap pasien yang sedang login (GET /api/v1/patients/me).
 *
 * Diambil sekali per request lalu disimpan di memori, dan ringkasannya
 * diperbarui ke session agar header portal menampilkan nama terbaru.
 */
class CurrentPatient
{
    /** Profil disimpan di session selama 5 menit agar tidak memanggil backend (±2 detik) di setiap halaman. */
    private const SESSION_KEY = 'meidac.patient.profile';

    private const TTL_SECONDS = 300;

    /** @var array<string, mixed>|null */
    private ?array $profile = null;

    public function __construct(
        private readonly MeidacApi $api,
        private readonly ApiSession $session,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function profile(bool $fresh = false): array
    {
        if ($this->profile !== null && ! $fresh) {
            return $this->profile;
        }

        $cached = session(self::SESSION_KEY);

        if (! $fresh && is_array($cached) && ($cached['expiresAt'] ?? 0) > now()->getTimestamp()) {
            return $this->profile = $cached['data'];
        }

        $this->remember($this->api->as('patient')->get('patients/me')->array());

        return $this->profile;
    }

    public function id(): int
    {
        return (int) ($this->profile()['id'] ?? 0);
    }

    public function name(): ?string
    {
        return $this->profile()['fullName'] ?? null;
    }

    /**
     * Data pasien untuk disalin ke kunjungan baru.
     *
     * @return array<string, mixed>
     */
    public function visitSnapshot(): array
    {
        return PatientSnapshot::fromApi($this->profile());
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function remember(array $profile): void
    {
        $this->profile = $profile;
        session([self::SESSION_KEY => ['data' => $profile, 'expiresAt' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp()]]);

        $this->session->updateUser('patient', [
            ...($this->session->user('patient') ?? []),
            'id' => $profile['id'] ?? null,
            'fullName' => $profile['fullName'] ?? null,
            'medicalRecordNumber' => $profile['medicalRecordNumber'] ?? null,
        ]);
    }
}
