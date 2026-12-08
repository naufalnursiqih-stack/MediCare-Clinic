<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Peserta rombongan MCU dari file yang diunggah.
 *
 * @property int $id
 * @property int $mcu_batch_id
 * @property string $nik
 * @property string $full_name
 * @property string|null $gender
 * @property Carbon|null $birth_date
 * @property string|null $job_position
 * @property string|null $work_area
 * @property string|null $employee_number
 * @property string|null $phone
 * @property string|null $patient_visit_id
 * @property Carbon|null $arrived_at
 */
class McuBatchParticipant extends Model
{
    protected $fillable = [
        'nik', 'full_name', 'gender', 'birth_date', 'job_position', 'work_area', 'employee_number', 'phone',
        'patient_visit_id', 'arrived_at',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'arrived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<McuBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(McuBatch::class, 'mcu_batch_id');
    }

    /**
     * @return BelongsTo<PatientVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'patient_visit_id');
    }
}
