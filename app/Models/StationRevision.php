<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat revisi hasil satu stasiun: siapa, kapan, alasan, dan isi sebelum direvisi.
 *
 * @property int $id
 * @property int $visit_station_id
 * @property string $patient_visit_id
 * @property string $role NURSE | DOCTOR
 * @property string $reason
 * @property array<string, mixed>|null $before
 * @property string|null $revised_by
 * @property Carbon $created_at
 */
class StationRevision extends Model
{
    public const ROLE_NURSE = 'NURSE';

    public const ROLE_DOCTOR = 'DOCTOR';

    public const UPDATED_AT = null;

    protected $fillable = ['visit_station_id', 'patient_visit_id', 'role', 'reason', 'before', 'revised_by'];

    protected function casts(): array
    {
        return ['before' => 'array', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<VisitStation, $this>
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(VisitStation::class, 'visit_station_id');
    }
}
