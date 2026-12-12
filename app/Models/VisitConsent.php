<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Persetujuan pasien untuk satu dokumen Master Consent pada satu kunjungan.
 * Merujuk versi dokumen yang ditandatangani (consent_template_id + template_version).
 *
 * @property int $id
 * @property string $patient_visit_id
 * @property string $document kode dokumen (mcu, hiv, narkoba, umum, pelepasan, ...)
 * @property int|null $consent_template_id
 * @property int|null $template_version
 * @property string $decision AGREE
 * @property Carbon $decided_at
 * @property string $signed_via PORTAL | FRONT_OFFICE
 * @property string|null $decided_by nama petugas bila ditandatangani di meja FO
 */
class VisitConsent extends Model
{
    public const AGREE = 'AGREE';

    public const VIA_PORTAL = 'PORTAL';

    public const VIA_FRONT_OFFICE = 'FRONT_OFFICE';

    protected $fillable = ['document', 'consent_template_id', 'template_version', 'decision', 'decided_at', 'signed_via', 'decided_by', 'forwarded_to_resume'];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'template_version' => 'integer',
            'forwarded_to_resume' => 'boolean',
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
     * @return BelongsTo<ConsentTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ConsentTemplate::class, 'consent_template_id');
    }
}
