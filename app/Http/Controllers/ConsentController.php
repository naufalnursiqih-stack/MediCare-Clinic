<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPatientVisit;
use App\Models\VisitConsent;
use App\Services\Meidac\CurrentPatient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ConsentController extends Controller
{
    use FindsPatientVisit;

    public function __construct(private readonly CurrentPatient $patient) {}

    /**
     * Daftar persetujuan, tanda tangan digital, dan preview surat.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $visit = $this->findVisit($request->query('visitId'), $this->patient);

        if (! $visit->needsConsent()) {
            return to_route('queue', ['visitId' => $visit->id]);
        }

        return Inertia::render('consent/index', [
            'visitId' => $visit->id,
            'purpose' => $visit->purpose,
            'documents' => VisitConsent::documentsFor($visit->purpose),
            'patient' => $this->patient->profile(),
        ]);
    }

    /**
     * Halaman baca dokumen persetujuan (mcu, hiv, narkoba, umum).
     */
    public function show(Request $request, string $document): Response
    {
        $visit = $this->findVisit($request->query('visitId'), $this->patient);

        return Inertia::render('consent/document', [
            'document' => $document,
            'visitId' => $visit->id,
        ]);
    }

    /**
     * Menyimpan keputusan persetujuan + tanda tangan, lalu mengambil nomor antrean.
     */
    public function store(Request $request): RedirectResponse
    {
        $visit = $this->findVisit($request->input('visitId'), $this->patient);

        // Kunjungan yang sudah diproses klinik (mis. didaftarkan langsung di Front Office) tidak diubah lagi.
        if (! $visit->needsConsent()) {
            return to_route('queue', ['visitId' => $visit->id]);
        }

        $documents = VisitConsent::documentsFor($visit->purpose);
        $decisionRules = collect($documents)
            ->mapWithKeys(fn (string $document) => ["decisions.{$document}" => ['required', Rule::in(VisitConsent::DECISIONS)]])
            ->all();

        $data = $request->validate([
            'decisions' => ['required', 'array:'.implode(',', $documents)],
            ...$decisionRules,
            'signature' => ['required', 'string', 'starts_with:data:image/png;base64,', 'max:2000000'],
        ], [
            'decisions.*.required' => 'Semua persetujuan wajib dipilih.',
        ]);

        $visit->recordConsents($data['decisions'], $data['signature']);
        Inertia::flash('success', 'Persetujuan berhasil disimpan.');

        return to_route('queue', ['visitId' => $visit->id]);
    }
}
