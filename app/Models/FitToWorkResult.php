<?php

namespace App\Models;

use App\Enums\FitStatus;
use App\Support\DocumentCounter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Keputusan Fit to Work dan sertifikat MCU.
 *
 * @property int $id
 * @property string $patient_visit_id
 * @property FitStatus $decision
 * @property FitStatus|null $suggested_decision
 * @property array<int, string>|null $restrictions
 * @property string|null $notes
 * @property string|null $follow_up_poli
 * @property Carbon|null $follow_up_date
 * @property string $certificate_number
 * @property string|null $decided_by
 * @property Carbon $decided_at
 */
class FitToWorkResult extends Model
{
    protected $fillable = [
        'decision', 'suggested_decision', 'restrictions', 'notes', 'medical_summary', 'follow_up_poli', 'follow_up_date',
        'certificate_number', 'decided_by', 'decided_at', 'revision', 'handed_over_at', 'handed_over_by',
    ];

    protected function casts(): array
    {
        return [
            'decision' => FitStatus::class,
            'suggested_decision' => FitStatus::class,
            'restrictions' => 'array',
            'medical_summary' => 'array',
            'follow_up_date' => 'date:Y-m-d',
            'decided_at' => 'datetime',
            'revision' => 'integer',
            'handed_over_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PatientVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'patient_visit_id');
    }

    /**
     * Nomor laporan/sertifikat MCU berikutnya, contoh: MCU/KMU/2026/12/0001. Urutan berlanjut sepanjang tahun (reset tahunan).
     */
    public static function nextCertificateNumber(): string
    {
        $yearPrefix = 'MCU/KMU/'.now()->format('Y').'/';
        $sequence = DocumentCounter::next(
            'certificate:'.now()->format('Y'),
            fn () => DocumentCounter::maxSequence(self::query()->where('certificate_number', 'like', $yearPrefix.'%')->pluck('certificate_number'), $yearPrefix),
        );

        return $yearPrefix.now()->format('m').'/'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
