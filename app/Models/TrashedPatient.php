<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pasien di Sampah: disembunyikan dari daftar, pencarian, dan pendaftaran.
 *
 * @property int $id
 * @property int $patient_id id pasien di backend MEIDAC
 * @property string|null $name
 * @property string|null $medical_record_number
 * @property string $reason
 * @property string|null $trashed_by
 * @property Carbon|null $purged_at
 * @property string|null $purged_by
 * @property string|null $original_nik NIK asli sebelum dilepas di backend
 * @property Carbon|null $nik_released_at
 * @property Carbon $created_at
 */
class TrashedPatient extends Model
{
    protected $fillable = ['patient_id', 'name', 'medical_record_number', 'reason', 'trashed_by', 'purged_at', 'purged_by', 'original_nik', 'nik_released_at'];

    protected function casts(): array
    {
        return ['patient_id' => 'integer', 'purged_at' => 'datetime', 'nik_released_at' => 'datetime'];
    }

    /** NIK penanda 16 digit untuk pasien yang dihapus permanen (unik per pasien). */
    public static function placeholderNik(int $patientId): string
    {
        return '0000'.str_pad((string) $patientId, 12, '0', STR_PAD_LEFT);
    }

    public static function isTrashed(?int $patientId): bool
    {
        return $patientId !== null && self::query()->where('patient_id', $patientId)->exists();
    }

    /**
     * Buang pasien di sampah dari daftar hasil backend.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function withoutTrashed(array $items): array
    {
        $trashed = self::query()->pluck('patient_id')->all();

        return array_values(array_filter($items, fn (array $item) => ! in_array((int) ($item['id'] ?? 0), $trashed, true)));
    }
}
