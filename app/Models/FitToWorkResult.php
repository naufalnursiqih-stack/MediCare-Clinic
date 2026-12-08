<?php

namespace App\Models;

use App\Enums\FitStatus;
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
 * @property Carbon $valid_until
 * @property string $certificate_number
 * @property string|null $decided_by
 * @property Carbon $decided_at
 */
class FitToWorkResult extends Model
{
    protected $fillable = [
        'decision', 'suggested_decision', 'restrictions', 'notes', 'follow_up_poli', 'follow_up_date',
        'valid_until', 'certificate_number', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decision' => FitStatus::class,
            'suggested_decision' => FitStatus::class,
            'restrictions' => 'array',
            'follow_up_date' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
            'decided_at' => 'datetime',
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
     * Nomor sertifikat berikutnya, contoh: MCU/KMU/2026/12/0001.
     */
    public static function nextCertificateNumber(): string
    {
        $prefix = 'MCU/KMU/'.now()->format('Y/m').'/';
        $last = self::query()->where('certificate_number', 'like', $prefix.'%')->max('certificate_number');
        $sequence = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
