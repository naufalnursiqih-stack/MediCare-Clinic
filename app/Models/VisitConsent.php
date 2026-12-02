<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $patient_visit_id
 * @property string $document
 * @property string $decision
 * @property Carbon $decided_at
 */
class VisitConsent extends Model
{
    public const DOCUMENTS = ['mcu', 'hiv', 'narkoba'];

    public const DECISIONS = ['AGREE', 'DISAGREE'];

    protected $fillable = ['document', 'decision', 'decided_at'];

    protected function casts(): array
    {
        return [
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
}
