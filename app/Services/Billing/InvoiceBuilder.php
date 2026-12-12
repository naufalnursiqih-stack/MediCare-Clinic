<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\CompanyInvoice;
use App\Models\PatientVisit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rekap tagihan perusahaan (corporate invoice) dari kunjungan MCU & Kontrol karyawan yang sudah selesai.
 *
 * @phpstan-type InvoiceItem array{date: string, patientName: string|null, medicalRecordNumber: string|null, purpose: string, service: string, treadmill: string|null, price: float, note: string|null}
 */
class InvoiceBuilder
{
    /** Lama jatuh tempo invoice (hari). */
    private const DUE_DAYS = 30;

    /**
     * Rekap per perusahaan yang belum ditagihkan pada periode tertentu.
     *
     * @return Collection<int, array{companyId: int, companyName: string, participants: int, lines: array<int, array{description: string, quantity: int, price: float}>, items: array<int, InvoiceItem>, total: float}>
     */
    public function pending(string $period): Collection
    {
        return $this->billableVisits($period)
            ->get()
            ->groupBy('company_id')
            ->map(fn (Collection $visits) => $this->summarize($visits))
            ->sortByDesc('total')
            ->values();
    }

    /**
     * Nama perusahaan dari kunjungannya (untuk laporan hasil terbit invoice massal).
     */
    public function companyName(int $companyId, string $period): ?string
    {
        return PatientVisit::query()->where('company_id', $companyId)->whereNotNull('company_name')->latest('visit_date')->value('company_name');
    }

    /**
     * Terbitkan invoice untuk satu perusahaan pada satu periode.
     */
    public function issue(int $companyId, string $period, ?string $staffName): CompanyInvoice
    {
        return DB::transaction(function () use ($companyId, $period, $staffName) {
            $visits = $this->billableVisits($period)->where('company_id', $companyId)->lockForUpdate()->get();

            if ($visits->isEmpty()) {
                throw ValidationException::withMessages(['company' => 'Tidak ada kunjungan yang belum ditagihkan untuk perusahaan ini.']);
            }

            $summary = $this->summarize($visits);

            $invoice = CompanyInvoice::create([
                'number' => CompanyInvoice::nextNumber(),
                'company_id' => $companyId,
                'company_name' => $summary['companyName'],
                'period' => $period,
                'lines' => $summary['lines'],
                'participants_count' => $summary['participants'],
                'total' => $summary['total'],
                'status' => InvoiceStatus::Issued,
                'issued_at' => today(),
                'due_at' => today()->addDays(self::DUE_DAYS),
                'issued_by' => $staffName,
            ]);

            PatientVisit::query()->whereKey($visits->modelKeys())->update(['company_invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    /**
     * Kunjungan selesai yang ditanggung perusahaan (MCU & Kontrol, atau yang dialihkan petugas), belum masuk invoice dan belum dibayar di kasir,
     * pada bulan `YYYY-MM`.
     *
     * @return Builder<PatientVisit>
     */
    private function billableVisits(string $period): Builder
    {
        // Selalu mulai dari tanggal 1 (format 'Y-m' saja memakai tanggal hari ini dan bisa meloncat bulan).
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfDay();

        return PatientVisit::query()
            ->billedToCompany()
            ->where('status', VisitStatus::Done)
            ->whereNull('company_invoice_id')
            ->whereNull('paid_at')
            ->whereBetween('visit_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
    }

    /**
     * @param  Collection<int, PatientVisit>  $visits
     * @return array{companyId: int, companyName: string, participants: int, lines: array<int, array{description: string, quantity: int, price: float}>, items: array<int, InvoiceItem>, total: float}
     */
    private function summarize(Collection $visits): array
    {
        [$mcuVisits, $otherVisits] = $visits->partition(fn (PatientVisit $visit) => $visit->isMcu());

        $lines = $mcuVisits
            ->groupBy(fn (PatientVisit $visit) => $visit->mcu_package_name.'|'.$visit->package_price.'|'.$visit->price_change_reason)
            ->map(fn (Collection $group) => [
                // FO-4: harga yang diubah FO tampil dengan alasannya.
                'description' => 'MCU '.$group->first()->mcu_package_name.($group->first()->price_change_reason ? ' — '.$group->first()->price_change_reason : ''),
                'quantity' => $group->count(),
                'price' => (float) $group->first()->package_price,
            ])
            ->values()
            ->all();

        // Tambahan treadmill & visus ditagihkan sebagai baris tersendiri.
        foreach (['treadmill_price' => 'Tambahan Treadmill', 'visus_price' => 'Tambahan Visus'] as $column => $description) {
            $mcuVisits->filter(fn (PatientVisit $visit) => $visit->{$column} !== null)
                ->groupBy(fn (PatientVisit $visit) => (string) $visit->{$column})
                ->each(function (Collection $group) use (&$lines, $column, $description) {
                    $lines[] = [
                        'description' => $description,
                        'quantity' => $group->count(),
                        'price' => (float) $group->first()->{$column},
                    ];
                });
        }

        // Kontrol & Pelayanan Umum yang dialihkan ke perusahaan.
        $otherVisits
            ->groupBy(fn (PatientVisit $visit) => self::serviceLine($visit).'|'.$visit->consultation_fee)
            ->each(function (Collection $group) use (&$lines) {
                $lines[] = [
                    'description' => self::serviceLine($group->first()),
                    'quantity' => $group->count(),
                    'price' => (float) $group->first()->consultation_fee,
                ];
            });

        return [
            'companyId' => (int) $visits->first()->company_id,
            'companyName' => (string) $visits->first()->company_name,
            'participants' => $visits->count(),
            'lines' => $lines,
            'items' => self::items($visits),
            'total' => (float) collect($lines)->sum(fn (array $line) => $line['quantity'] * $line['price']),
        ];
    }

    /**
     * Rincian per kunjungan untuk tabel invoice: tanggal, pasien, jenis, tujuan, treadmill, harga.
     *
     * @param  Collection<int, PatientVisit>  $visits
     * @return array<int, InvoiceItem>
     */
    public static function items(Collection $visits): array
    {
        return $visits
            ->sortBy(fn (PatientVisit $visit) => $visit->visit_date->toDateString().'|'.$visit->patient_name)
            ->map(fn (PatientVisit $visit) => [
                'date' => $visit->visit_date->toDateString(),
                'patientName' => $visit->patient_name,
                'medicalRecordNumber' => $visit->medical_record_number,
                'purpose' => match ($visit->purpose) {
                    VisitPurpose::Mcu => 'MCU',
                    VisitPurpose::Control => 'Kontrol',
                    default => $visit->purpose->label(),
                },
                'service' => $visit->isMcu() ? (string) $visit->mcu_package_name : self::controlService($visit),
                'treadmill' => $visit->isMcu() ? match (true) {
                    $visit->treadmill_price !== null => 'Tambahan',
                    $visit->includes_treadmill => 'Termasuk paket',
                    default => 'Tidak',
                } : null,
                'price' => (float) $visit->totalPrice(),
                // FO-4: alasan perubahan harga (nama petugas tidak ditampilkan).
                'note' => $visit->price_change_reason,
            ])
            ->values()
            ->all();
    }

    private static function controlService(PatientVisit $visit): string
    {
        return $visit->destination_poli ?? 'Poli Umum';
    }

    private static function serviceLine(PatientVisit $visit): string
    {
        return $visit->purpose === VisitPurpose::Control ? 'Kontrol '.self::controlService($visit) : $visit->purpose->label();
    }
}
