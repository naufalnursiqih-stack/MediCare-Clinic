<?php

namespace App\Http\Controllers\Cms\PoliMcu;

use App\Enums\FitStatus;
use App\Enums\VisitPurpose;
use App\Http\Controllers\Controller;
use App\Models\PatientVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Riwayat MCU: peserta yang sudah diperiksa (semua tanggal), untuk membuka kembali resume,
 * pemeriksaan fisik, laporan, dan sertifikat. Perubahan dilakukan lewat revisi beralasan.
 */
class HistoryController extends Controller
{
    private const PER_PAGE = 25;

    public function __invoke(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $decision = FitStatus::tryFrom((string) $request->query('decision'));
        $from = $this->date($request->query('from')) ?? today()->subDays(30);
        $until = $this->date($request->query('until')) ?? today();
        $status = in_array($request->query('status'), ['decided', 'pending'], true) ? $request->query('status') : null;

        $visits = PatientVisit::query()
            ->with(['fitToWork', 'stations'])
            ->where('purpose', VisitPurpose::Mcu)
            // Sudah diperiksa: pemeriksaan fisik selesai atau sertifikat sudah terbit.
            ->where(fn ($query) => $query->whereHas('fitToWork')->orWhereHas('examination', fn ($query) => $query->whereNotNull('examined_at')))
            // whereDate: kolom tanggal bisa tersimpan dengan jam (SQLite), jadi bandingkan bagian tanggalnya saja.
            ->whereDate('visit_date', '>=', $from->toDateString())
            ->whereDate('visit_date', '<=', $until->toDateString())
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw('LOWER(patient_name) LIKE ?', ['%'.mb_strtolower($search).'%'])
                ->orWhereRaw("LOWER(COALESCE(medical_record_number, '')) LIKE ?", ['%'.mb_strtolower($search).'%'])
                ->orWhereRaw("LOWER(COALESCE(company_name, '')) LIKE ?", ['%'.mb_strtolower($search).'%'])
                ->orWhere('nik', $search)))
            ->when($decision, fn ($query) => $query->whereHas('fitToWork', fn ($query) => $query->where('decision', $decision)))
            ->when($status === 'decided', fn ($query) => $query->whereHas('fitToWork'))
            ->when($status === 'pending', fn ($query) => $query->whereDoesntHave('fitToWork'))
            ->latest('visit_date')
            ->latest('registered_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('cms/poli-mcu/history', [
            'visits' => [
                'items' => collect($visits->items())->map(fn (PatientVisit $visit) => [
                    'id' => $visit->id,
                    'visitDate' => $visit->visit_date->toDateString(),
                    'queueNumber' => $visit->queue_number,
                    'patientName' => $visit->patient_name,
                    'medicalRecordNumber' => $visit->medical_record_number,
                    'companyName' => $visit->company_name,
                    'jobPosition' => $visit->job_position,
                    'packageName' => $visit->mcu_package_name,
                    'decision' => $visit->fitToWork?->decision->value,
                    'certificateNumber' => $visit->fitToWork?->certificate_number,
                    'needsReview' => $visit->review_requested_at !== null,
                    'allStationsDone' => $visit->allStationsDone(),
                ]),
                'meta' => ['page' => $visits->currentPage(), 'totalPages' => $visits->lastPage(), 'total' => $visits->total(), 'limit' => $visits->perPage()],
            ],
            'filters' => array_filter([
                'search' => $search,
                'decision' => $decision?->value,
                'status' => $status,
                'from' => $from->toDateString(),
                'until' => $until->toDateString(),
            ]),
            'fitStatuses' => collect(FitStatus::cases())->map(fn (FitStatus $status) => ['value' => $status->value, 'label' => $status->label()]),
        ]);
    }

    private function date(mixed $value): ?Carbon
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value) : null;
    }
}
