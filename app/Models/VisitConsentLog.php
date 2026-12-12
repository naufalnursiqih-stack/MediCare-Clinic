<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat consent kunjungan: ditandatangani, pasien bertanya, dikembalikan ke pasien,
 * ditandatangani di meja FO, dibatalkan, kedaluwarsa. Data lama tidak pernah ditimpa.
 *
 * @property int $id
 * @property string $patient_visit_id
 * @property string $action
 * @property string|null $note
 * @property string|null $actor null = pasien / sistem
 * @property Carbon $created_at
 */
class VisitConsentLog extends Model
{
    public const SIGNED = 'SIGNED';

    public const QUESTION = 'QUESTION';

    public const RETURNED = 'RETURNED';

    public const SIGNED_AT_FO = 'SIGNED_AT_FO';

    public const CANCELLED = 'CANCELLED';

    public const EXPIRED = 'EXPIRED';

    public const LABELS = [
        self::SIGNED => 'Consent ditandatangani pasien',
        self::QUESTION => 'Pasien belum setuju / ada pertanyaan',
        self::RETURNED => 'Dikembalikan ke pasien untuk diisi ulang',
        self::SIGNED_AT_FO => 'Consent ditandatangani di meja Front Office',
        self::CANCELLED => 'Kunjungan dibatalkan',
        self::EXPIRED => 'Kunjungan kedaluwarsa',
    ];

    public const UPDATED_AT = null;

    protected $fillable = ['action', 'note', 'actor'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<PatientVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'patient_visit_id');
    }
}
