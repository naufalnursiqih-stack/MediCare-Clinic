<?php

namespace App\Models;

use App\Support\ImageDataUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Foto wajah pasien dari kamera (portal pasien atau Front Office).
 *
 * @property int $id
 * @property int $patient_id ID pasien di backend MEIDAC
 * @property string $photo data URL JPEG
 * @property string|null $taken_by nama petugas, null bila diambil pasien sendiri
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PatientPhoto extends Model
{
    /** Batas ukuran data URL (±375 KB gambar). */
    public const MAX_LENGTH = 500_000;

    /** Lebar maksimal foto yang disimpan (px). */
    public const MAX_WIDTH = 480;

    protected $fillable = ['patient_id', 'photo', 'taken_by'];

    protected function casts(): array
    {
        return [
            'patient_id' => 'integer',
        ];
    }

    /**
     * Data URL foto pasien, atau null bila belum ada.
     */
    public static function urlFor(?int $patientId): ?string
    {
        return $patientId ? self::query()->where('patient_id', $patientId)->value('photo') : null;
    }

    /**
     * Apakah pasien sudah berfoto hari ini (foto diambil ulang setiap kunjungan).
     */
    public static function takenTodayFor(?int $patientId): bool
    {
        return $patientId !== null && self::query()->where('patient_id', $patientId)->whereDate('updated_at', today())->exists();
    }

    /**
     * Simpan (atau ganti) foto pasien.
     */
    public static function store(int $patientId, string $photo, ?string $takenBy): self
    {
        // Diperkecil di server (lebar maks. 480 px, JPEG) agar hemat penyimpanan.
        $photo = ImageDataUrl::shrink($photo, self::MAX_WIDTH);

        return self::query()->updateOrCreate(['patient_id' => $patientId], ['photo' => $photo, 'taken_by' => $takenBy]);
    }

    /**
     * Aturan validasi data URL foto dari kamera.
     *
     * @return array<int, string>
     */
    public static function rules(): array
    {
        return ['required', 'string', 'max:'.self::MAX_LENGTH, ImageDataUrl::rule(['image/jpeg', 'image/png'])];
    }
}
