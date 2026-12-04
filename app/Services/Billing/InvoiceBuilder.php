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
 * Rekap tagihan perusahaan (corporate invoice) dari kunjungan MCU yang sudah selesai.
 */
class InvoiceBuilder
{
    /** Lama jatuh tempo invoice (hari). */
    private const DUE_DAYS = 30;

    /**
     * Rekap per perusahaan yang belum ditagihkan pada periode tertentu.
     *
     * @return Collection<int, array{companyId: int, companyName: string, participants: int, lines: array<int, array{description: string, quantity: int, price: float}>, total: float}>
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
     * Kunjungan MCU selesai, ber-perusahaan, belum masuk invoice, pada bulan `YYYY-MM`.
     *
     * @return Builder<PatientVisit>
     */
    private function billableVisits(string $period): Builder
    {
        // Selalu mulai dari tanggal 1 (format 'Y-m' saja memakai tanggal hari ini dan bisa meloncat bulan).
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfDay();

        return PatientVisit::query()
            ->where('purpose', VisitPurpose::Mcu)
            ->where('status', VisitStatus::Done)
            ->whereNotNull('company_id')
            ->whereNull('company_invoice_id')
            ->whereBetween('visit_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
    }

    /**
     * @param  Collection<int, PatientVisit>  $visits
     * @return array{companyId: int, companyName: string, participants: int, lines: array<int, array{description: string, quantity: int, price: float}>, total: float}
     */
    private function summarize(Collection $visits): array
    {
        $lines = $visits
            ->groupBy(fn (PatientVisit $visit) => $visit->mcu_package_name.'|'.$visit->package_price)
            ->map(fn (Collection $group) => [
                'description' => 'MCU '.$group->first()->mcu_package_name,
                'quantity' => $group->count(),
                'price' => (float) $group->first()->package_price,
            ])
            ->values()
            ->all();

        // Tambahan treadmill ditagihkan sebagai baris tersendiri.
        $treadmillVisits = $visits->filter(fn (PatientVisit $visit) => $visit->treadmill_price !== null);

        $treadmillVisits->groupBy(fn (PatientVisit $visit) => (string) $visit->treadmill_price)->each(function (Collection $group) use (&$lines) {
            $lines[] = [
                'description' => 'Tambahan Treadmill',
                'quantity' => $group->count(),
                'price' => (float) $group->first()->treadmill_price,
            ];
        });

        return [
            'companyId' => (int) $visits->first()->company_id,
            'companyName' => (string) $visits->first()->company_name,
            'participants' => $visits->count(),
            'lines' => $lines,
            'total' => (float) collect($lines)->sum(fn (array $line) => $line['quantity'] * $line['price']),
        ];
    }
}
