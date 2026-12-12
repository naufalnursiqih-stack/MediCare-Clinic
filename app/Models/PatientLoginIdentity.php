<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pasangan NIK / No. HP → email akun portal pasien.
 *
 * Backend MEIDAC hanya menerima email saat login, sedangkan pasien masuk dengan NIK atau No. HP.
 * Pasangan ini dicatat saat pasien mendaftar, dan setiap kali data pasien dibaca atau diubah di CMS.
 *
 * @property int $id
 * @property string $email
 * @property int|null $patient_id
 * @property string|null $nik
 * @property string|null $phone
 */
class PatientLoginIdentity extends Model
{
    protected $fillable = ['email', 'patient_id', 'nik', 'phone'];

    protected function casts(): array
    {
        return ['patient_id' => 'integer'];
    }

    /**
     * No. HP dalam bentuk baku: hanya angka, diawali 0 (+62 / 62 diganti 0).
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        }

        return strlen($digits) >= 8 ? $digits : null;
    }

    /**
     * Catat pasangan NIK / No. HP → email. Email kosong diabaikan.
     */
    public static function remember(?string $email, ?string $nik, ?string $phone, ?int $patientId = null): void
    {
        $email = mb_strtolower(trim((string) $email));
        $values = array_filter([
            'nik' => preg_replace('/\D+/', '', (string) $nik) ?: null,
            'phone' => self::normalizePhone($phone),
            'patient_id' => $patientId ?: null,
        ], fn ($value) => $value !== null);

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::query()->updateOrCreate(['email' => $email], $values);

            return;
        }

        // Data pasien tanpa email (mis. respons PATCH): perbarui NIK / No. HP akun yang sudah dikenal.
        if ($patientId) {
            self::query()->where('patient_id', $patientId)->update(collect($values)->except('patient_id')->all());
        }
    }

    /**
     * Catat dari data pasien backend (GET/PATCH cms/patients/{id} atau patients/me).
     *
     * @param  array<string, mixed>  $patient
     */
    public static function rememberPatient(array $patient): void
    {
        $account = is_array($patient['account'] ?? null) ? $patient['account'] : [];

        self::remember(
            (string) ($account['email'] ?? $patient['email'] ?? ''),
            isset($patient['nik']) ? (string) $patient['nik'] : null,
            isset($patient['phone']) ? (string) $patient['phone'] : null,
            isset($patient['id']) ? (int) $patient['id'] : null,
        );
    }

    /**
     * Catat dari beberapa data pasien sekaligus (daftar pasien CMS).
     *
     * @param  iterable<int, mixed>  $patients
     */
    public static function rememberMany(iterable $patients): void
    {
        foreach ($patients as $patient) {
            if (is_array($patient)) {
                self::rememberPatient($patient);
            }
        }
    }

    /**
     * Email akun yang cocok dengan NIK atau No. HP. Satu No. HP bisa dipakai beberapa pasien (mis. keluarga).
     *
     * @return array<int, string>
     */
    public static function emailsFor(string $identifier): array
    {
        $digits = preg_replace('/\D+/', '', $identifier) ?? '';

        if ($digits === '') {
            return [];
        }

        $phone = self::normalizePhone($identifier);

        return self::query()
            ->where(fn ($query) => $query->where('nik', $digits)->when($phone, fn ($query) => $query->orWhere('phone', $phone)))
            ->orderByRaw('CASE WHEN nik = ? THEN 0 ELSE 1 END', [$digits])
            ->limit(5)
            ->pluck('email')
            ->all();
    }
}
