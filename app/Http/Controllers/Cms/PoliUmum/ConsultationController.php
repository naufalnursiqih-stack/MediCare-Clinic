<?php

namespace App\Http\Controllers\Cms\PoliUmum;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\GeneralConsultation;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Services\Mcu\Anthropometry;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pemeriksaan dokter Poli Umum: keluhan & riwayat, pemeriksaan fisik, diagnosis, tindakan & resep.
 * Antropometri dan tanda vital sudah diukur Front Office dan hanya ditampilkan di sini.
 */
class ConsultationController extends Controller
{
    public function show(PatientVisit $visit): Response
    {
        $this->ensureReadyForDoctor($visit);
        // Membuka halaman tidak mengubah status; dokter menekan "Mulai periksa" (lihat start()).
        $visit->load(['examination', 'consultation']);

        $consultation = $visit->consultation;

        return Inertia::render('cms/poli-umum/consultation', [
            'visit' => VisitResource::make($visit),
            'photo' => PatientPhoto::urlFor($visit->patient_id),
            'measurements' => Anthropometry::summaryOf($visit->examination),
            'measuredBy' => $visit->examination?->measured_by,
            'consultation' => [
                'complaint' => $consultation?->complaint ?? $visit->complaint ?? '',
                'illness_history' => $consultation?->illness_history ?? '',
                'physical_exam' => $consultation?->physical_exam ?? '',
                'diagnosis' => $consultation?->diagnosis ?? '',
                'therapy' => $consultation?->therapy ?? '',
                'prescription' => $consultation?->prescription ?? '',
                'notes' => $consultation?->notes ?? '',
            ],
            'examinedBy' => $consultation?->examined_by,
            'history' => $this->previousConsultations($visit),
        ]);
    }

    /**
     * Tombol "Mulai periksa": kunjungan menjadi "Sedang diperiksa".
     */
    public function start(PatientVisit $visit): RedirectResponse
    {
        $this->ensureReadyForDoctor($visit);

        DB::transaction(function () use ($visit) {
            $locked = PatientVisit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($locked->status === VisitStatus::Waiting) {
                $locked->update(['status' => VisitStatus::InProgress]);
            }
        });

        Inertia::flash('success', "Pemeriksaan {$visit->patient_name} dimulai.");

        return to_route('cms.poli-umum.consultation', $visit);
    }

    /**
     * Simpan hasil pemeriksaan dokter dan tandai kunjungan selesai.
     */
    public function update(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $this->ensureReadyForDoctor($visit);

        $data = $request->validate([
            'complaint' => ['required', 'string', 'max:2000'],
            'illness_history' => ['nullable', 'string', 'max:2000'],
            'physical_exam' => ['nullable', 'string', 'max:2000'],
            'diagnosis' => ['required', 'string', 'max:255'],
            'therapy' => ['nullable', 'string', 'max:2000'],
            'prescription' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'complaint.required' => 'Isi keluhan utama pasien.',
            'diagnosis.required' => 'Isi diagnosis.',
        ]);

        DB::transaction(function () use ($visit, $data, $session) {
            $visit->consultation()->updateOrCreate([], [
                ...$data,
                'examined_by' => $session->name('cms'),
                'examined_at' => now(),
            ]);

            $visit->update([
                'status' => VisitStatus::Done,
                'finished_at' => $visit->finished_at ?? now(),
            ]);
        });

        Inertia::flash('success', "Pemeriksaan {$visit->patient_name} tersimpan.");

        $next = PatientVisit::query()
            ->queuedToday()
            ->whereIn('purpose', VisitPurpose::seenByGeneralDoctor())
            ->where('status', VisitStatus::Waiting)
            ->orderBy('queue_sequence')
            ->first();

        return $next ? to_route('cms.poli-umum.consultation', $next) : to_route('cms.poli-umum.home');
    }

    /**
     * Hanya kunjungan Pelayanan Umum/Kontrol yang sudah diverifikasi Front Office yang bisa diperiksa dokter.
     */
    private function ensureReadyForDoctor(PatientVisit $visit): void
    {
        abort_unless(in_array($visit->purpose, VisitPurpose::seenByGeneralDoctor(), true), 404);
        abort_unless(in_array($visit->status, VisitStatus::queued(), true), 404);
    }

    /**
     * Riwayat pemeriksaan Poli Umum sebelumnya untuk pasien yang sama.
     *
     * @return array<int, array{date: string, diagnosis: string, therapy: string|null, prescription: string|null, examinedBy: string|null}>
     */
    private function previousConsultations(PatientVisit $visit): array
    {
        if ($visit->patient_id === null) {
            return [];
        }

        return GeneralConsultation::query()
            ->whereHas('visit', fn ($query) => $query->where('patient_id', $visit->patient_id)->whereKeyNot($visit->id))
            ->latest('examined_at')
            ->limit(5)
            ->get()
            ->map(fn (GeneralConsultation $consultation) => [
                'date' => ($consultation->examined_at ?? $consultation->created_at)->toDateString(),
                'diagnosis' => $consultation->diagnosis,
                'therapy' => $consultation->therapy,
                'prescription' => $consultation->prescription,
                'examinedBy' => $consultation->examined_by,
            ])
            ->all();
    }
}
