<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan klinik (kunci–nilai) yang bisa diubah dari CMS.
 *
 * @property string $key
 * @property string|null $value
 */
class ClinicSetting extends Model
{
    public const CONSULTATION_FEE = 'general_consultation_fee';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    /**
     * Tarif konsultasi Pelayanan Umum & Kontrol. Bawaan dari config bila belum pernah diubah di CMS.
     */
    public static function consultationFee(): float
    {
        $value = self::query()->whereKey(self::CONSULTATION_FEE)->value('value');

        return $value !== null ? (float) $value : (float) config('clinic.general_consultation_fee');
    }

    public static function setConsultationFee(float $fee): void
    {
        self::query()->updateOrCreate(['key' => self::CONSULTATION_FEE], ['value' => (string) $fee]);
    }
}
