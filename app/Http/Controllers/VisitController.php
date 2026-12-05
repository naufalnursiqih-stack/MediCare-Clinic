<?php

namespace App\Http\Controllers;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Services\Meidac\CurrentPatient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kunjungan dari portal pasien: Medical Check Up (antrean M-) atau Pelayanan Umum (antrean U-).
 */
class VisitController extends Controller
{
    public function __construct(private readonly CurrentPatient $patient) {}

    /**
     * Halaman mulai kunjungan. Bila hari ini sudah ada kunjungan yang belum selesai,
     * pasien langsung diarahkan ke langkah berikutnya dari kunjungan itu.
     */
    public function create(): Response|RedirectResponse
    {
        $openVisit = $this->openVisitToday();

        if ($openVisit !== null) {
            return $this->continueVisit($openVisit);
        }

        return Inertia::render('visit/start', [
            'photo' => PatientPhoto::urlFor($this->patient->id()),
            'photoTakenToday' => PatientPhoto::takenTodayFor($this->patient->id()),
        ]);
    }

    /**
     * Foto wajah dari kamera, diambil sebelum pasien memilih tujuan kunjungan.
     * Disimpan di aplikasi ini (backend MEIDAC belum punya endpoint foto).
     */
    public function storePhoto(Request $request): RedirectResponse
    {
        $data = $request->validate(['photo' => PatientPhoto::rules()], ['photo.max' => 'Ukuran foto terlalu besar.']);

        PatientPhoto::store($this->patient->id(), $data['photo'], null);
        Inertia::flash('success', 'Foto berhasil disimpan. Silakan pilih tujuan kunjungan.');

        return to_route('visit.create');
    }

    /**
     * Membuat kunjungan sesuai tujuan yang dipilih pasien, lalu lanjut ke halaman persetujuan.
     *
     * Backend MEIDAC Fase 1 belum punya endpoint kunjungan, sehingga kunjungan
     * disimpan di database aplikasi ini (tabel `patient_visits`).
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'purpose' => ['sometimes', Rule::in([VisitPurpose::Mcu->value, VisitPurpose::General->value])],
        ], ['purpose.in' => 'Tujuan kunjungan tidak tersedia.']);
        $openVisit = $this->openVisitToday();

        // Foto wajah wajib diambil dulu, kecuali perangkat pasien tidak punya kamera (foto lalu diambil Front Office).
        if ($openVisit === null && ! $request->boolean('skip_photo') && ! PatientPhoto::takenTodayFor($this->patient->id())) {
            throw ValidationException::withMessages(['photo' => 'Ambil foto wajah terlebih dahulu sebelum memilih tujuan kunjungan.']);
        }

        $visit = $openVisit ?? PatientVisit::create([
            ...$this->patient->visitSnapshot(),
            'source' => PatientVisit::SOURCE_PORTAL,
            'purpose' => VisitPurpose::from($data['purpose'] ?? VisitPurpose::Mcu->value),
            'status' => VisitStatus::WaitingConsent,
            'visit_date' => today(),
        ]);

        return $this->continueVisit($visit);
    }

    private function openVisitToday(): ?PatientVisit
    {
        return PatientVisit::query()
            ->where('patient_id', $this->patient->id())
            ->whereDate('visit_date', today())
            ->where('status', '!=', VisitStatus::Done)
            ->latest()
            ->first();
    }

    private function continueVisit(PatientVisit $visit): RedirectResponse
    {
        return $visit->status === VisitStatus::WaitingConsent
            ? to_route('consent.index', ['visitId' => $visit->id])
            : to_route('queue', ['visitId' => $visit->id]);
    }
}
