<?php

namespace App\Models;

use App\Enums\VisitStatus;
use Database\Factories\ControlScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal kontrol pasien ke poli tertentu.
 *
 * @property int $id
 * @property int|null $patient_id ID pasien di backend MEIDAC
 * @property string $patient_name
 * @property string|null $medical_record_number
 * @property string|null $phone
 * @property string $poli
 * @property Carbon $control_date
 * @property string|null $reason
 * @property string $source MANUAL | FIT_TO_WORK
 * @property string|null $source_visit_id kunjungan MCU asal rujukan
 * @property string|null $patient_visit_id kunjungan Kontrol hasil check-in
 * @property Carbon|null $checked_in_at
 * @property string|null $created_by
 */
class ControlSchedule extends Model
{
    /** @use HasFactory<ControlScheduleFactory> */
    use HasFactory;

    public const SOURCE_MANUAL = 'MANUAL';

    public const SOURCE_FIT_TO_WORK = 'FIT_TO_WORK';

    protected $fillable = [
        'patient_id', 'patient_name', 'medical_record_number', 'phone', 'poli', 'control_date', 'reason',
        'source', 'source_visit_id', 'patient_visit_id', 'checked_in_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'patient_id' => 'integer',
            'control_date' => 'date:Y-m-d',
            'checked_in_at' => 'datetime',
        ];
    }

    /**
     * Kunjungan Kontrol yang dibuat saat check-in.
     *
     * @return BelongsTo<PatientVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'patient_visit_id');
    }

    /**
     * @return BelongsTo<PatientVisit, $this>
     */
    public function sourceVisit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'source_visit_id');
    }

    /**
     * SCHEDULED (terjadwal), MISSED (terlewat), CHECKED_IN (hadir, dalam antrean), DONE (selesai diperiksa).
     */
    public function status(): string
    {
        if ($this->patient_visit_id === null) {
            return $this->control_date->isBefore(today()) ? 'MISSED' : 'SCHEDULED';
        }

        return $this->visit?->status === VisitStatus::Done ? 'DONE' : 'CHECKED_IN';
    }
}
