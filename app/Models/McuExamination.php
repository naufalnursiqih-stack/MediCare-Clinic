<?php

namespace App\Models;

use App\Enums\ResultFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pemeriksaan Poli MCU: triage & antropometri, anamnesa okupasi, pemeriksaan fisik.
 *
 * @property int $id
 * @property string $patient_visit_id
 * @property string|null $height_cm
 * @property string|null $weight_kg
 * @property string|null $waist_cm
 * @property int|null $systolic
 * @property int|null $diastolic
 * @property int|null $pulse
 * @property int|null $respiration
 * @property string|null $temperature
 * @property array<int, string>|null $exposures
 * @property string|null $ppe_usage
 * @property string|null $work_accident
 * @property string|null $smoking
 * @property string|null $alcohol
 * @property array<int, string>|null $medical_history
 * @property string|null $complaint
 * @property array<string, string>|null $physical_findings
 * @property string|null $examined_by
 * @property Carbon|null $examined_at
 */
class McuExamination extends Model
{
    protected $fillable = [
        'height_cm', 'weight_kg', 'waist_cm', 'systolic', 'diastolic', 'pulse', 'respiration', 'temperature',
        'exposures', 'ppe_usage', 'work_accident', 'smoking', 'alcohol', 'medical_history', 'complaint',
        'physical_findings', 'examined_by', 'examined_at',
    ];

    protected function casts(): array
    {
        return [
            'exposures' => 'array',
            'medical_history' => 'array',
            'physical_findings' => 'array',
            'examined_at' => 'datetime',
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
     * Ringkasan hasil stasiun Pemeriksaan Fisik untuk resume & monitoring.
     *
     * @return array{flag: ResultFlag, summary: string}
     */
    public function assessment(?string $gender): array
    {
        $notes = [];
        $bmi = $this->bodyMassIndex();
        $waistLimit = $gender === 'P' ? 80 : 90;

        if ($bmi !== null && ($bmi >= 25 || $bmi < 18.5)) {
            $notes[] = 'IMT '.str_replace('.', ',', (string) $bmi);
        }

        if ($this->waist_cm && (float) $this->waist_cm >= $waistLimit) {
            $notes[] = "lingkar perut {$this->waist_cm} cm (obesitas sentral)";
        }

        if (($this->systolic ?? 0) >= 140 || ($this->diastolic ?? 0) >= 90) {
            $notes[] = "TD {$this->systolic}/{$this->diastolic} mmHg";
        }

        foreach (array_filter($this->physical_findings ?? []) as $system => $finding) {
            $notes[] = "{$system}: {$finding}";
        }

        $isCritical = ($this->systolic ?? 0) >= 180 || ($this->diastolic ?? 0) >= 110;

        return [
            'flag' => $isCritical ? ResultFlag::Critical : ($notes === [] ? ResultFlag::Normal : ResultFlag::Attention),
            'summary' => $notes === [] ? 'Dalam batas normal' : ucfirst(implode(' · ', $notes)),
        ];
    }

    /**
     * Indeks massa tubuh, null bila tinggi/berat belum diisi.
     */
    public function bodyMassIndex(): ?float
    {
        if (! $this->height_cm || ! $this->weight_kg) {
            return null;
        }

        return round((float) $this->weight_kg / (((float) $this->height_cm / 100) ** 2), 1);
    }
}
