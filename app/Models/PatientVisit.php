<?php

namespace App\Models;

use App\Enums\McuType;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use Database\Factories\PatientVisitFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kunjungan pasien. Dibuat dari portal pasien, pendaftaran Front Office, atau check-in rombongan.
 *
 * @property string $id
 * @property string $source PORTAL | FRONT_OFFICE | BATCH
 * @property int|null $patient_id ID pasien di backend MEIDAC
 * @property string|null $patient_name
 * @property string|null $medical_record_number
 * @property string|null $nik
 * @property string|null $gender
 * @property Carbon|null $birth_date
 * @property string|null $phone
 * @property int|null $company_id
 * @property string|null $company_name
 * @property string|null $job_position
 * @property string|null $work_area
 * @property VisitPurpose $purpose
 * @property McuType|null $mcu_type
 * @property int|null $mcu_package_id
 * @property string|null $mcu_package_name
 * @property string|null $package_price
 * @property bool $includes_treadmill
 * @property string|null $treadmill_price null bila treadmill tidak dipilih atau sudah termasuk paket
 * @property string|null $consultation_fee tarif konsultasi Pelayanan Umum
 * @property int|null $company_invoice_id
 * @property string|null $destination_poli
 * @property string|null $complaint
 * @property VisitStatus $status
 * @property Carbon $visit_date
 * @property int|null $queue_sequence
 * @property string|null $queue_number
 * @property string|null $signature
 * @property Carbon|null $consented_at
 * @property Carbon|null $registered_at
 * @property Carbon|null $finished_at
 */
class PatientVisit extends Model
{
    /** @use HasFactory<PatientVisitFactory> */
    use HasFactory, HasUuids;

    public const SOURCE_PORTAL = 'PORTAL';

    public const SOURCE_FRONT_OFFICE = 'FRONT_OFFICE';

    public const SOURCE_BATCH = 'BATCH';

    protected $fillable = [
        'source',
        'patient_id',
        'patient_name',
        'medical_record_number',
        'nik',
        'gender',
        'birth_date',
        'phone',
        'company_id',
        'company_name',
        'job_position',
        'work_area',
        'purpose',
        'mcu_type',
        'mcu_package_id',
        'mcu_package_name',
        'package_price',
        'includes_treadmill',
        'treadmill_price',
        'consultation_fee',
        'destination_poli',
        'complaint',
        'status',
        'visit_date',
        'signature',
        'consented_at',
        'registered_at',
        'finished_at',
    ];

    protected $hidden = ['signature'];

    protected function casts(): array
    {
        return [
            'patient_id' => 'integer',
            'company_id' => 'integer',
            'mcu_package_id' => 'integer',
            'package_price' => 'decimal:2',
            'includes_treadmill' => 'boolean',
            'treadmill_price' => 'decimal:2',
            'consultation_fee' => 'decimal:2',
            'purpose' => VisitPurpose::class,
            'mcu_type' => McuType::class,
            'status' => VisitStatus::class,
            'birth_date' => 'date',
            'visit_date' => 'date',
            'consented_at' => 'datetime',
            'registered_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<VisitConsent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(VisitConsent::class);
    }

    /**
     * @return HasMany<VisitStation, $this>
     */
    public function stations(): HasMany
    {
        return $this->hasMany(VisitStation::class)->orderBy('sequence');
    }

    /**
     * @return HasOne<McuExamination, $this>
     */
    public function examination(): HasOne
    {
        return $this->hasOne(McuExamination::class);
    }

    /**
     * @return HasOne<FitToWorkResult, $this>
     */
    public function fitToWork(): HasOne
    {
        return $this->hasOne(FitToWorkResult::class);
    }

    /**
     * @return HasOne<GeneralConsultation, $this>
     */
    public function consultation(): HasOne
    {
        return $this->hasOne(GeneralConsultation::class);
    }

    /**
     * @return BelongsTo<CompanyInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CompanyInvoice::class, 'company_invoice_id');
    }

    /**
     * Kunjungan yang sudah masuk antrean klinik hari ini.
     *
     * @param  Builder<self>  $query
     */
    public function scopeQueuedToday(Builder $query): void
    {
        $query->whereDate('visit_date', today())->whereIn('status', VisitStatus::queued());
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
     * Persetujuan portal hanya diminta selama kunjungan masih menunggu persetujuan.
     * Kunjungan walk-in dari Front Office sudah berjalan, jadi tidak perlu persetujuan portal.
     */
    public function needsConsent(): bool
    {
        return $this->status === VisitStatus::WaitingConsent && ! $this->hasConsented();
    }

    public function isMcu(): bool
    {
        return $this->purpose === VisitPurpose::Mcu;
    }

    public function isGeneral(): bool
    {
        return $this->purpose === VisitPurpose::General;
    }

    /**
     * Total biaya kunjungan: harga paket + tambahan treadmill (MCU), atau tarif konsultasi (Pelayanan Umum).
     */
    public function totalPrice(): ?float
    {
        if ($this->package_price === null && $this->consultation_fee === null) {
            return null;
        }

        return (float) ($this->package_price ?? 0) + (float) ($this->treadmill_price ?? 0) + (float) ($this->consultation_fee ?? 0);
    }

    /**
     * Persentase stasiun yang sudah selesai (0–100).
     */
    public function progress(): int
    {
        $stations = $this->stations;

        if ($stations->isEmpty()) {
            return $this->status === VisitStatus::Done ? 100 : 0;
        }

        return (int) round($stations->where('status', StationStatus::Done)->count() / $stations->count() * 100);
    }

    public function allStationsDone(): bool
    {
        return $this->stations->isNotEmpty()
            && $this->stations->every(fn (VisitStation $station) => $station->status === StationStatus::Done);
    }

    /**
     * Simpan keputusan persetujuan + tanda tangan dari portal, lalu ambil nomor antrean.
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
            $this->status = VisitStatus::WaitingRegistration;
            $this->assignQueueNumber();
            $this->save();
        });
    }

    /**
     * Nomor antrean berurutan per tanggal dan jenis kunjungan, contoh: M-001, U-002, K-001.
     * Dipanggil di dalam transaksi.
     *
     * Baris dikunci lalu nilai terbesar dihitung di PHP, karena PostgreSQL menolak
     * `SELECT MAX(...) FOR UPDATE` (FOR UPDATE tidak boleh dipakai bersama fungsi agregat).
     */
    public function assignQueueNumber(): void
    {
        if ($this->queue_number !== null) {
            return;
        }

        $lastSequence = self::query()
            ->whereDate('visit_date', $this->visit_date)
            ->where('purpose', $this->purpose)
            ->lockForUpdate()
            ->pluck('queue_sequence')
            ->max();

        $this->queue_sequence = ((int) $lastSequence) + 1;
        $this->queue_number = sprintf('%s-%03d', $this->purpose->queuePrefix(), $this->queue_sequence);
    }
}
