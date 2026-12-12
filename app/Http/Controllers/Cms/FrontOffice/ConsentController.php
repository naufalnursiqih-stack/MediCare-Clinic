<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\VisitStatus;
use App\Http\Controllers\ArrivalController as PatientArrival;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\ConsentTemplate;
use App\Models\PatientVisit;
use App\Models\VisitConsent;
use App\Models\VisitConsentLog;
use App\Services\Clinic\VisitConsents;
use App\Support\ApiSession;
use App\Support\ImageDataUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consent di meja Front Office (keputusan diskusi A1):
 * - pasien walk-in & pasien yang bertanya menandatangani di layar FO setelah dijelaskan petugas;
 * - kunjungan bisa dikembalikan ke pasien untuk diisi ulang di HP, atau dibatalkan.
 * Setiap aksi tercatat di riwayat consent kunjungan.
 */
class ConsentController extends Controller
{
    public function __construct(private readonly VisitConsents $consents) {}

    public function show(PatientVisit $visit): Response|RedirectResponse
    {
        abort_if($visit->status->isClosed(), 404, 'Kunjungan ini sudah berakhir.');
        $visit->load('consentLogs');

        $pending = $this->consents->pending($visit);

        return Inertia::render('cms/front-office/consent', [
            'visit' => VisitResource::make($visit),
            'documents' => $pending->map(fn (ConsentTemplate $template) => $template->toDocument())->all(),
            'signed' => $visit->consents()->with('template')->get()->map(fn (VisitConsent $consent) => [
                'document' => $consent->document,
                'title' => $consent->template?->content['shortTitle'] ?? $consent->document,
                'version' => $consent->template_version,
                'decidedAt' => $consent->decided_at->toIso8601String(),
                'signedVia' => $consent->signed_via,
                'decidedBy' => $consent->decided_by,
                // FO-2: diteruskan ke resume & PDF hasil.
                'forwarded' => $consent->forwarded_to_resume,
            ]),
            'logs' => $visit->consentLogs->map(fn (VisitConsentLog $log) => [
                'action' => $log->action,
                'label' => VisitConsentLog::LABELS[$log->action] ?? $log->action,
                'note' => $log->note,
                'actor' => $log->actor ?? 'Pasien / sistem',
                'at' => $log->created_at->toIso8601String(),
            ]),
            'canReturnToPatient' => in_array($visit->status, VisitStatus::beforeFrontOffice(), true) && $visit->source === PatientVisit::SOURCE_PORTAL,
            'canCancel' => in_array($visit->status, VisitStatus::beforeFrontOffice(), true),
        ]);
    }

    /**
     * FO-2: FO memilih consent yang diteruskan ke resume (hanya untuk kunjungan ini).
     */
    public function forward(Request $request, PatientVisit $visit, string $document): RedirectResponse
    {
        $data = $request->validate(['forwarded' => ['required', 'boolean']]);
        $consent = $visit->consents()->where('document', $document)->firstOrFail();
        $consent->update(['forwarded_to_resume' => (bool) $data['forwarded']]);

        return back();
    }

    /**
     * Pasien menandatangani di layar FO setelah dijelaskan petugas.
     */
    public function store(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $wasIntake = $visit->intake_pending;
        $pending = $this->consents->pending($visit);
        $keys = $pending->pluck('key')->all();
        $staff = $session->name('cms');

        if ($keys === []) {
            $this->consents->completeWithoutSigning($visit, $staff);
        } else {
            $data = $request->validate([
                'agreements' => ['required', 'array:'.implode(',', $keys)],
                ...collect($keys)->mapWithKeys(fn (string $key) => ["agreements.{$key}" => ['accepted']])->all(),
                'signature' => ['required', 'string', 'max:2000000', ImageDataUrl::rule(['image/png'])],
            ], [
                'agreements.*.accepted' => 'Semua persetujuan wajib disetujui pasien.',
                'agreements.required' => 'Semua persetujuan wajib disetujui pasien.',
            ]);

            $this->consents->sign($visit, $pending, ImageDataUrl::shrink($data['signature'], 600, keepPng: true), VisitConsent::VIA_FRONT_OFFICE, $staff);
        }

        // Ditandatangani di meja FO berarti pasien sudah di klinik: langsung dapat nomor antrean.
        PatientArrival::markArrived($visit->refresh());

        Inertia::flash('success', "Persetujuan {$visit->patient_name} tersimpan.");

        // Pasien yang tanda vitalnya diukur saat dipanggil (intake).
        if ($wasIntake) {
            if ($visit->fresh()->intake_pending) {
                // Persetujuan saat pendaftaran: cetak struk, pasien menunggu dipanggil untuk tanda vital.
                Inertia::flash('success', "Persetujuan {$visit->patient_name} tersimpan. Cetak struk; pasien menunggu dipanggil untuk tanda vital.");

                return to_route('cms.visits.slip', $visit);
            }

            return to_route('cms.front-office.queue');
        }

        // Walk-in yang sudah disubmit langsung ke slip; pasien portal lanjut ke verifikasi & tanda vital.
        return in_array($visit->fresh()->status, VisitStatus::queued(), true)
            ? to_route('cms.visits.slip', $visit)
            : to_route('cms.front-office.registration', ['visit' => $visit->id]);
    }

    /**
     * Kembalikan ke pasien: pasien mengisi ulang persetujuan di HP-nya.
     */
    public function returnToPatient(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $this->consents->returnToPatient($visit, $data['note'] ?? null, $session->name('cms'));
        Inertia::flash('success', "{$visit->patient_name} diminta mengisi ulang persetujuan di HP.");

        return to_route('cms.front-office.registration');
    }

    /**
     * Batalkan kunjungan (mis. pasien tetap tidak setuju). Alasan wajib.
     */
    public function cancel(Request $request, PatientVisit $visit, ApiSession $session): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Isi alasan pembatalan.']);

        $this->consents->cancel($visit, $data['note'], $session->name('cms'));
        Inertia::flash('success', "Kunjungan {$visit->patient_name} dibatalkan.");

        return to_route('cms.front-office.registration');
    }
}
