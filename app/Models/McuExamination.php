<?php

namespace App\Models;

use App\Enums\ResultFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pemeriksaan MCU: antropometri (diukur Front Office saat registrasi),
 * anamnesa & pemeriksaan fisik (Poli MCU, susunan formulir di ExaminationForm).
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
 * @property string|null $measured_by
 * @property Carbon|null $measured_at
 * @property array<int, string>|null $exposures
 * @property string|null $ppe_usage
 * @property string|null $work_accident
 * @property array{date?: string|null, place?: string|null, type?: string|null, body_part?: string|null, outcome?: string|null, days_off?: int|null, description?: string|null}|null $work_accident_details
 * @property string|null $smoking
 * @property string|null $alcohol
 * @property array<int, string>|null $medical_history
 * @property string|null $complaint
 * @property array<string, array{value: string|null, side: string|null, note: string|null}>|null $anamnesis
 * @property array<string, string>|null $physical_findings ringkasan temuan, {"Mata · Katarak": "Ada (Kanan)"}
 * @property array<string, array{value: string|null, side: string|null, note: string|null}>|null $physical_exam
 * @property array<string, string>|null $odontogram {"18": "C"}
 * @property string|null $other_notes
 * @property Carbon|null $control_date
 * @property string|null $examined_by
 * @property Carbon|null $examined_at
 */
class McuExamination extends Model
{
    /** Pilihan jenis kecelakaan kerja pada anamnesa okupasi. */
    public const ACCIDENT_TYPES = [
        'Terjatuh / terpeleset', 'Terjepit', 'Tertimpa / terbentur benda', 'Terpotong / tersayat', 'Tertusuk',
        'Tersengat listrik', 'Luka bakar', 'Kecelakaan kendaraan', 'Paparan bahan kimia', 'Lainnya',
    ];

    /** Akibat kecelakaan kerja. */
    public const ACCIDENT_OUTCOMES = ['Sembuh total', 'Sembuh dengan gejala sisa', 'Cacat sebagian', 'Cacat tetap'];

    protected $fillable = [
        'height_cm', 'weight_kg', 'waist_cm', 'systolic', 'diastolic', 'pulse', 'respiration', 'temperature',
        'measured_by', 'measured_at', 'fo_systolic', 'fo_diastolic', 'bp_rechecked_by',
        'exposures', 'ppe_usage', 'work_accident', 'work_accident_details', 'smoking', 'alcohol', 'medical_history', 'complaint', 'anamnesis',
        'physical_findings', 'physical_exam', 'odontogram', 'other_notes', 'control_date', 'examined_by', 'examined_at',
    ];

    protected function casts(): array
    {
        return [
            'measured_at' => 'datetime',
            'exposures' => 'array',
            'work_accident_details' => 'array',
            'medical_history' => 'array',
            'anamnesis' => 'array',
            'physical_findings' => 'array',
            'physical_exam' => 'array',
            'odontogram' => 'array',
            'control_date' => 'date:Y-m-d',
            'examined_at' => 'datetime',
        ];
    }

    /**
     * Antropometri (TB, BB, TD) sudah diukur Front Office.
     */
    public function hasMeasurements(): bool
    {
        return $this->height_cm !== null && $this->weight_kg !== null && $this->systolic !== null;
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
