<?php

namespace App\Models;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 */
class VisitStation extends Model
{
    protected $fillable = ['station', 'sequence', 'status', 'result', 'flag', 'recorded_by', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'station' => McuStation::class,
            'status' => StationStatus::class,
            'flag' => ResultFlag::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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
