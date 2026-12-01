<?php

namespace App\Models;

use Database\Factories\PatientVisitFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property string $id
 * @property int $patient_id
 * @property string|null $patient_name
 * @property string $purpose
 * @property string $status
 * @property \Illuminate\Support\Carbon $visit_date
 * @property int|null $queue_sequence
 * @property string|null $queue_number
 * @property string|null $signature
 * @property \Illuminate\Support\Carbon|null $consented_at
 */
class PatientVisit extends Model
{
    /** @use HasFactory<PatientVisitFactory> */
    use HasFactory, HasUuids;

    public const PURPOSES = ['MCU', 'GENERAL'];

    public const STATUS_WAITING_CONSENT = 'WAITING_CONSENT';

    public const STATUS_WAITING_REGISTRATION = 'WAITING_REGISTRATION';

    /** Awalan nomor antrean: antrean MCU dan Umum dipisahkan. */
    private const QUEUE_PREFIXES = ['MCU' => 'M', 'GENERAL' => 'U'];

    protected $fillable = [
        'patient_id',
        'patient_name',
        'purpose',
        'status',
        'visit_date',
        'signature',
        'consented_at',
    ];

    protected $hidden = ['signature'];

    protected function casts(): array
    {
        return [
            'patient_id' => 'integer',
            'visit_date' => 'date',
            'consented_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<VisitConsent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(VisitConsent::class);
    }

    public function isOwnedBy(int $patientId): bool
    {
        return $this->patient_id === $patientId;
    }

    public function hasConsented(): bool
    {
        return $this->consented_at !== null;
    }

    /**
     * Simpan keputusan persetujuan + tanda tangan, lalu ambil nomor antrean.
     *
     * @param  array<string, string>  $decisions  contoh: ['mcu' => 'AGREE', 'hiv' => 'DISAGREE']
     */
    public function recordConsents(array $decisions, string $signature): void
    {
        DB::transaction(function () use ($decisions, $signature) {
            foreach ($decisions as $document => $decision) {
                $this->consents()->updateOrCreate(
                    ['document' => $document],
                    ['decision' => $decision, 'decided_at' => now()],
                );
            }

            $this->signature = $signature;
            $this->consented_at = now();
            $this->status = self::STATUS_WAITING_REGISTRATION;
            $this->assignQueueNumber();
            $this->save();
        });
    }

    /**
     * Nomor antrean berurutan per tanggal dan jenis layanan, contoh: M-001, U-002.
     */
    private function assignQueueNumber(): void
    {
        if ($this->queue_number !== null) {
            return;
        }

        $lastSequence = self::query()
            ->whereDate('visit_date', $this->visit_date)
            ->where('purpose', $this->purpose)
            ->lockForUpdate()
            ->max('queue_sequence');

        $this->queue_sequence = ((int) $lastSequence) + 1;
        $this->queue_number = sprintf('%s-%03d', self::QUEUE_PREFIXES[$this->purpose] ?? 'Q', $this->queue_sequence);
    }
}
