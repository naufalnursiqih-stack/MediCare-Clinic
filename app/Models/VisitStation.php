<?php

namespace App\Models;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satu stasiun pada rute pemeriksaan peserta MCU.
 *
 * @property int $id
 * @property string $patient_visit_id
 * @property McuStation $station
 * @property int $sequence
 * @property StationStatus $status
 * @property string|null $result
 * @property ResultFlag|null $flag
 * @property string|null $recorded_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property array<string, mixed>|null $measurements isian nakes unit penunjang
 * @property string|null $nurse_notes
 * @property string|null $performed_by
 * @property Carbon|null $submitted_at
 * @property string|null $reading kode kesimpulan dokter pembaca
 * @property string|null $reading_notes
 * @property string|null $read_by
 * @property Carbon|null $read_at
 */
class VisitStation extends Model
{
    protected $fillable = [
        'station', 'sequence', 'status', 'result', 'flag', 'recorded_by', 'started_at', 'finished_at',
        'measurements', 'nurse_notes', 'performed_by', 'submitted_at', 'reading', 'reading_notes', 'read_by', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'station' => McuStation::class,
            'status' => StationStatus::class,
            'flag' => ResultFlag::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'measurements' => 'array',
            'submitted_at' => 'datetime',
            'read_at' => 'datetime',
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
     * @return HasMany<StationAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(StationAttachment::class)->select(['id', 'visit_station_id', 'file_name', 'mime_type', 'size', 'uploaded_by', 'created_at']);
    }
}
