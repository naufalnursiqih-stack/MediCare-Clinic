<?php

namespace App\Models;

use App\Enums\McuType;
use App\Enums\PaymentMethod;
use App\Enums\StationStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Support\DocumentCounter;
use Database\Factories\PatientVisitFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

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
 * @property bool $includes_visus
 * @property string|null $visus_price null bila visus tidak dipilih atau sudah termasuk paket
 * @property string|null $consultation_fee tarif konsultasi Pelayanan Umum
 * @property int|null $company_invoice_id
 * @property bool|null $is_self_pay penanggung pilihan petugas: true = bayar sendiri, false = invoice perusahaan, null = bawaan jenis kunjungan
 * @property string|null $receipt_number nomor kwitansi pembayaran langsung pasien
 * @property PaymentMethod|null $payment_method
 * @property Carbon|null $paid_at
 * @property string|null $paid_by nama petugas kasir
 * @property string|null $destination_poli
 * @property string|null $complaint
 * @property VisitStatus $status
 * @property Carbon $visit_date
 * @property int|null $queue_sequence
 * @property string|null $queue_number
 * @property string|null $signature
 * @property Carbon|null $consented_at
 * @property Carbon|null $arrived_at pasien tiba di klinik (QR kedatangan / ditandai FO)
 * @property bool $intake_pending nomor antrean sudah keluar, tanda vital & persetujuan menunggu dipanggil
 * @property Carbon|null $vitals_called_at dipanggil ke meja tanda vital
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

    /** Jenis kunjungan karyawan perusahaan yang ditagihkan lewat invoice perusahaan. */
    public const BILLED_TO_COMPANY = [VisitPurpose::Mcu, VisitPurpose::Control];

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
        'includes_visus',
        'visus_price',
        'consultation_fee',
        'examinations',
        'examination_changes',
        'original_package_price',
        'price_change_reason',
        'is_self_pay',
        'receipt_number',
        'payment_method',
        'paid_at',
        'paid_by',
        'destination_poli',
        'complaint',
        'status',
        'visit_date',
        'signature',
        'consented_at',
        'arrived_at',
        'intake_pending',
        'vitals_called_at',
        'review_requested_at',
        'review_reason',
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
            'includes_visus' => 'boolean',
            'visus_price' => 'decimal:2',
            'consultation_fee' => 'decimal:2',
            'examinations' => 'array',
            'examination_changes' => 'array',
            'original_package_price' => 'decimal:2',
            'is_self_pay' => 'boolean',
            'payment_method' => PaymentMethod::class,
            'paid_at' => 'datetime',
            'purpose' => VisitPurpose::class,
            'mcu_type' => McuType::class,
            'status' => VisitStatus::class,
            'birth_date' => 'date:Y-m-d',
            'visit_date' => 'date:Y-m-d',
            'consented_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'arrived_at' => 'datetime',
            'intake_pending' => 'boolean',
            'vitals_called_at' => 'datetime',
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
     * @return HasMany<VisitConsentLog, $this>
     */
    public function consentLogs(): HasMany
    {
        return $this->hasMany(VisitConsentLog::class)->latest('id');
    }

    /**
     * @return HasMany<VisitStation, $this>
     */
    public function stations(): HasMany
    {
        return $this->hasMany(VisitStation::class)->orderBy('sequence');
    }

    /**
     * Stasiun tempat pasien sedang diperiksa atau sedang dipanggil (selain $exceptStationId).
     * Satu pasien tidak bisa dipanggil dua unit sekaligus.
     */
    public function busyStation(?int $exceptStationId = null): ?VisitStation
    {
        // "Dipanggil" ikut dihitung selama masa cadangan panggilan belum habis.
        return $this->stations()
            ->where(fn (Builder $query) => $query
                ->where('status', StationStatus::InProgress)
                ->orWhere(fn (Builder $called) => $called
                    ->where('status', StationStatus::Called)
                    ->where('called_at', '>=', now()->subMinutes((int) config('clinic.call_reserve_minutes')))))
            ->when($exceptStationId !== null, fn (Builder $query) => $query->whereKeyNot($exceptStationId))
            ->first();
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
     * Sertifikat lama yang sudah diganti revisi (status DICABUT), terbaru di atas.
     *
     * @return HasMany<CertificateHistory, $this>
     */
    public function certificateHistories(): HasMany
    {
        return $this->hasMany(CertificateHistory::class)->latest('revoked_at');
    }

    /**
     * @return HasMany<StationRevision, $this>
     */
    public function stationRevisions(): HasMany
    {
        return $this->hasMany(StationRevision::class)->latest('id');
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

    /**
     * Kunjungan yang dibayar langsung oleh pasien: MCU & Kontrol perorangan (tanpa perusahaan) dan Pelayanan Umum.
     * MCU & Kontrol karyawan perusahaan ditagihkan lewat invoice perusahaan.
     *
     * @param  Builder<PatientVisit>  $query
     */
    public function scopeBilledToPatient(Builder $query): void
    {
        $query->whereIn('status', VisitStatus::queued())
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('purpose', VisitPurpose::Mcu)->whereNotNull('package_price'))
                ->orWhere(fn (Builder $query) => $query->where('purpose', '!=', VisitPurpose::Mcu)->whereNotNull('consultation_fee')))
            ->where(fn (Builder $query) => $query
                ->whereNull('company_id')
                ->orWhere('is_self_pay', true)
                ->orWhere(fn (Builder $query) => $query->whereNull('is_self_pay')->whereNotIn('purpose', self::BILLED_TO_COMPANY)));
    }

    public function isBilledToPatient(): bool
    {
        return in_array($this->status, VisitStatus::queued(), true)
            && $this->totalPrice() !== null
            && ! $this->isBilledToCompany();
    }

    /**
     * Kunjungan karyawan perusahaan yang masuk invoice perusahaan, tidak dibayar di kasir.
     * Bawaannya MCU & Kontrol; petugas bisa mengalihkan kunjungan apa pun (termasuk Pelayanan Umum).
     */
    public function isBilledToCompany(): bool
    {
        if ($this->company_id === null) {
            return false;
        }

        return $this->is_self_pay === null ? in_array($this->purpose, self::BILLED_TO_COMPANY, true) : ! $this->is_self_pay;
    }

    /**
     * Kunjungan yang ditanggung perusahaan (masuk invoice).
     *
     * @param  Builder<PatientVisit>  $query
     */
    public function scopeBilledToCompany(Builder $query): void
    {
        $query->whereNotNull('company_id')
            ->where(fn (Builder $query) => $query
                ->where('is_self_pay', false)
                ->orWhere(fn (Builder $query) => $query->whereNull('is_self_pay')->whereIn('purpose', self::BILLED_TO_COMPANY)));
    }

    /**
     * Penanggung biaya masih bisa diubah (bayar sendiri ↔ invoice perusahaan): pasien terkait perusahaan,
     * belum dibayar di kasir, dan belum masuk invoice yang terbit.
     */
    public function canSwitchPayer(): bool
    {
        return $this->company_id !== null
            && in_array($this->status, VisitStatus::queued(), true)
            && ! $this->isPaid()
            && $this->company_invoice_id === null;
    }

    /**
     * Rincian biaya untuk kwitansi pasien.
     *
     * @return array<int, array{description: string, amount: float}>
     */
    public function billLines(): array
    {
        return array_values(array_filter([
            $this->package_price !== null ? ['description' => 'MCU '.$this->mcu_package_name, 'amount' => (float) $this->package_price] : null,
            $this->treadmill_price !== null ? ['description' => 'Tambahan Treadmill', 'amount' => (float) $this->treadmill_price] : null,
            $this->visus_price !== null ? ['description' => 'Tambahan Visus', 'amount' => (float) $this->visus_price] : null,
            $this->consultation_fee !== null ? ['description' => 'Konsultasi '.($this->destination_poli ?? $this->purpose->label()), 'amount' => (float) $this->consultation_fee] : null,
        ]));
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * Nomor kwitansi berikutnya, contoh: KW/KMU/2026/12/0001. Urutan berlanjut sepanjang tahun (reset tahunan).
     */
    public static function nextReceiptNumber(): string
    {
        $yearPrefix = 'KW/KMU/'.now()->format('Y').'/';
        $sequence = DocumentCounter::next(
            'receipt:'.now()->format('Y'),
            fn () => DocumentCounter::maxSequence(self::query()->where('receipt_number', 'like', $yearPrefix.'%')->pluck('receipt_number'), $yearPrefix),
        );

        return $yearPrefix.now()->format('m').'/'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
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
     * Persetujuan portal diminta selama kunjungan menunggu persetujuan (termasuk setelah dikembalikan FO).
     * Pasien yang didaftarkan langsung di FO menandatangani di layar FO.
     */
    public function needsConsent(): bool
    {
        return $this->status === VisitStatus::WaitingConsent;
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
     * Total biaya kunjungan: harga paket + tambahan treadmill/visus (MCU), atau tarif konsultasi (Pelayanan Umum).
     */
    public function totalPrice(): ?float
    {
        if ($this->package_price === null && $this->consultation_fee === null) {
            return null;
        }

        return (float) ($this->package_price ?? 0) + (float) ($this->treadmill_price ?? 0) + (float) ($this->visus_price ?? 0) + (float) ($this->consultation_fee ?? 0);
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

        return (int) round($stations->filter(fn (VisitStation $station) => $station->status->isFinished())->count() / $stations->count() * 100);
    }

    /**
     * Pemeriksaan yang tidak dilakukan hari ini dan masih menunggu hasil susulan/rujukan.
     * Selama ada, resume & sertifikat berstatus DRAF.
     *
     * @return array<int, array{station: string, reason: ?string, plan: string}>
     */
    public function pendingFollowUps(): array
    {
        return $this->stations
            ->filter(fn (VisitStation $station) => $station->status === StationStatus::NotPerformed
                && in_array($station->follow_up_plan, ['SUSULAN', 'RUJUKAN'], true))
            ->map(fn (VisitStation $station) => [
                'station' => $station->station->label(),
                'reason' => $station->not_performed_reason,
                'plan' => $station->follow_up_plan,
            ])
            ->values()
            ->all();
    }

    public function allStationsDone(): bool
    {
        return $this->stations->isNotEmpty()
            && $this->stations->every(fn (VisitStation $station) => $station->status->isFinished());
    }

    /**
     * Nomor antrean berurutan per tanggal dan jenis kunjungan, contoh: M-001, U-002, K-001.
     * Dipanggil di dalam transaksi.
     *
     * Baris dikunci lalu nilai terbesar dihitung di PHP, karena PostgreSQL menolak
     * `SELECT MAX(...) FOR UPDATE` (FOR UPDATE tidak boleh dipakai bersama fungsi agregat).
     */
    /**
     * Tanda vital dan persetujuan sudah lengkap: pasien boleh dipanggil stasiun pemeriksaan.
     */
    public function refreshIntake(): void
    {
        if (! $this->intake_pending) {
            return;
        }

        $this->load('examination');

        if ($this->consented_at !== null && $this->examination?->hasMeasurements()) {
            $this->forceFill(['intake_pending' => false, 'vitals_called_at' => null])->save();
        }
    }

    public function assignQueueNumber(): void
    {
        if ($this->queue_number !== null) {
            return;
        }

        $date = Carbon::parse($this->visit_date)->toDateString();

        // Penghitung per tanggal & jenis kunjungan yang dikunci: nomor tidak pernah kembar walau diambil bersamaan.
        $this->queue_sequence = DocumentCounter::next(
            "queue:{$date}:{$this->purpose->value}",
            fn () => (int) self::query()->whereDate('visit_date', $date)->where('purpose', $this->purpose)->max('queue_sequence'),
        );
        $this->queue_number = sprintf('%s-%03d', $this->purpose->queuePrefix(), $this->queue_sequence);
    }
}
