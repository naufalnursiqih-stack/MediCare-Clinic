<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Hasil pemeriksaan dokter Poli Umum untuk satu kunjungan Pelayanan Umum.
 *
 * @property int $id
 * @property string $patient_visit_id
 * @property string $complaint keluhan utama
 * @property string|null $illness_history riwayat penyakit sekarang / dahulu
 * @property string|null $physical_exam
 * @property string $diagnosis
 * @property string|null $therapy tindakan / edukasi
 * @property string|null $prescription resep obat
 * @property string|null $notes catatan / rujukan
 * @property string|null $examined_by
 * @property Carbon|null $examined_at
 */
class GeneralConsultation extends Model
{
    protected $fillable = [
        'complaint',
        'illness_history',
        'physical_exam',
        'diagnosis',
        'therapy',
        'prescription',
        'notes',
        'examined_by',
        'examined_at',
    ];

    protected function casts(): array
    {
        return [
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
}
