<?php

namespace App\Http\Controllers;

use App\Enums\VisitStatus;
use App\Http\Controllers\Concerns\FindsPatientVisit;
use App\Models\ConsentTemplate;
use App\Models\VisitConsent;
use App\Services\Clinic\VisitConsents;
use App\Services\Meidac\CurrentPatient;
use App\Support\ImageDataUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Persetujuan pasien di portal (keputusan diskusi A1):
 * semua dokumen wajib disetujui; bila belum setuju / ada pertanyaan, pasien diarahkan ke Front Office.
 */
class ConsentController extends Controller
{
    use FindsPatientVisit;

    public function __construct(
        private readonly CurrentPatient $patient,
        private readonly VisitConsents $consents,
    ) {}

    /**
     * Daftar dokumen persetujuan, tanda tangan digital, dan preview surat.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $visit = $this->findVisit($request->query('visitId'), $this->patient);

        if (! $visit->needsConsent()) {
            return to_route('queue', ['visitId' => $visit->id]);
        }

        $pending = $this->consents->pending($visit);

        // Semua dokumen masih berlaku dari persetujuan tahunan: tidak perlu tanda tangan baru.
        if ($pending->isEmpty()) {
            $this->consents->completeWithoutSigning($visit);
            Inertia::flash('success', 'Persetujuan Anda masih berlaku.');

            return to_route('queue', ['visitId' => $visit->id]);
        }

        return Inertia::render('consent/index', [
            'visitId' => $visit->id,
            'purpose' => $visit->purpose,
            'documents' => $pending->map(fn (ConsentTemplate $template) => $template->toDocument())->all(),
            'patient' => $this->patient->profile(),
        ]);
    }

    /**
     * Halaman baca satu dokumen persetujuan (versi yang berlaku untuk kunjungan ini).
     */
    public function show(Request $request, string $document): Response
    {
        $visit = $this->findVisit($request->query('visitId'), $this->patient);
        $template = $this->consents->documentsFor($visit)->firstWhere('key', $document);

        abort_if($template === null, 404, 'Dokumen persetujuan tidak ditemukan.');

        return Inertia::render('consent/document', [
            'document' => $template->toDocument(),
            'visitId' => $visit->id,
        ]);
    }

    /**
     * Semua dokumen disetujui + tanda tangan → menunggu verifikasi Front Office.
     */
    public function store(Request $request): RedirectResponse
    {
        $visit = $this->findVisit($request->input('visitId'), $this->patient);

        // Kunjungan yang sudah diproses klinik (mis. didaftarkan langsung di Front Office) tidak diubah lagi.
        if (! $visit->needsConsent()) {
            return to_route('queue', ['visitId' => $visit->id]);
        }

        $pending = $this->consents->pending($visit);
        $keys = $pending->pluck('key')->all();

        $data = $request->validate([
            'agreements' => ['required', 'array:'.implode(',', $keys)],
            ...collect($keys)->mapWithKeys(fn (string $key) => ["agreements.{$key}" => ['accepted']])->all(),
            'signature' => ['required', 'string', 'max:2000000', ImageDataUrl::rule(['image/png'])],
        ], [
            'agreements.*.accepted' => 'Semua persetujuan wajib disetujui. Bila ada yang belum jelas, pilih "Saya belum setuju / ada pertanyaan".',
            'agreements.required' => 'Semua persetujuan wajib disetujui.',
        ]);

        // Tanda tangan diperkecil (tetap PNG) agar hemat penyimpanan.
        $this->consents->sign($visit, $pending, ImageDataUrl::shrink($data['signature'], 600, keepPng: true), VisitConsent::VIA_PORTAL);
        Inertia::flash('success', 'Persetujuan berhasil disimpan.');

        return to_route('queue', ['visitId' => $visit->id]);
    }

    /**
     * "Saya belum setuju / ada pertanyaan": kunjungan ditandai perlu penjelasan, tanpa nomor antrean.
     */
    public function question(Request $request): RedirectResponse
    {
        $visit = $this->findVisit($request->input('visitId'), $this->patient);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        if ($visit->status === VisitStatus::WaitingConsent) {
            $this->consents->markQuestion($visit, $data['note'] ?? null);
        }

        Inertia::flash('success', 'Silakan menuju meja Front Office. Petugas akan menjelaskan persetujuan kepada Anda.');

        return to_route('queue', ['visitId' => $visit->id]);
    }
}
