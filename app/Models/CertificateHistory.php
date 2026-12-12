<?php

namespace App\Models;

use App\Enums\FitStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sertifikat MCU yang sudah diganti revisi. Statusnya DICABUT; nomor barunya bersufiks -R1, -R2, ...
 *
 * @property int $id
 * @property string $patient_visit_id
 * @property string $certificate_number
 * @property FitStatus $decision
 * @property array<int, string>|null $restrictions
 * @property string|null $notes
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $handed_over_at
 * @property Carbon $revoked_at
 * @property string|null $revoked_by
 * @property string|null $revoke_reason
 */
class CertificateHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'patient_visit_id', 'certificate_number', 'decision', 'restrictions', 'notes', 'decided_by', 'decided_at',
        'handed_over_at', 'revoked_at', 'revoked_by', 'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'decision' => FitStatus::class,
            'restrictions' => 'array',
            'decided_at' => 'datetime',
            'handed_over_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->certificate_number,
            'decision' => $this->decision->value,
            'decisionLabel' => $this->decision->label(),
            'decidedBy' => $this->decided_by,
            'decidedAt' => $this->decided_at?->toIso8601String(),
            'handedOverAt' => $this->handed_over_at?->toIso8601String(),
            'revokedAt' => $this->revoked_at->toIso8601String(),
            'revokedBy' => $this->revoked_by,
            'revokeReason' => $this->revoke_reason,
        ];
    }
}
