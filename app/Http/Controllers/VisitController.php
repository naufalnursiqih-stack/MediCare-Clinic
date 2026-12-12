<?php

namespace App\Http\Controllers;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Http\Controllers\Concerns\FindsPatientVisit;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Models\TrashedPatient;
use App\Services\Clinic\VisitConsents;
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
    use FindsPatientVisit;

    public function __construct(private readonly CurrentPatient $patient) {}

    /**
     * Halaman mulai kunjungan. Bila hari ini sudah ada kunjungan yang belum selesai,
     * pasien langsung diarahkan ke langkah berikutnya dari kunjungan itu.
     */
    public function create(Request $request): Response|RedirectResponse
    {
        $openVisit = $this->openVisitToday();

        // ?baru=1: pasien yang sudah punya kunjungan aktif boleh membuat kunjungan kedua dengan tujuan lain
        // (mis. sedang MCU lalu sakit dan butuh Pelayanan Umum).
        if ($openVisit !== null && ! $request->boolean('baru')) {
            return $this->continueVisit($openVisit);
        }

        // Kunjungan sebelumnya kedaluwarsa (tidak datang): pasien cukup memilih tujuan lagi untuk hari ini.
        $expired = PatientVisit::query()
            ->where('patient_id', $this->patient->id())
            ->where('status', VisitStatus::Expired)
            ->where('visit_date', '>=', today()->subDays(30))
            ->latest('visit_date')
            ->first();

        return Inertia::render('visit/start', [
            'photo' => PatientPhoto::urlFor($this->patient->id()),
            'photoTakenToday' => PatientPhoto::takenTodayFor($this->patient->id()),
            'openVisit' => $openVisit ? ['id' => $openVisit->id, 'purpose' => $openVisit->purpose->value] : null,
            'expiredVisit' => $expired ? ['date' => $expired->visit_date->toDateString(), 'purpose' => $expired->purpose->value] : null,
        ]);
    }

    /**
     * Pasien membatalkan kunjungannya sendiri selama Front Office belum submit.
     */
    public function cancel(Request $request, VisitConsents $consents): RedirectResponse
    {
        $visit = $this->findVisit($request->input('visitId'), $this->patient);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $consents->cancel($visit, $data['note'] ?? null, null);
        Inertia::flash('success', 'Kunjungan dibatalkan.');

        return to_route('visit.create');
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
        $purpose = VisitPurpose::from($data['purpose'] ?? VisitPurpose::Mcu->value);

        if (TrashedPatient::isTrashed($this->patient->id())) {
            throw ValidationException::withMessages(['purpose' => 'Akun Anda tidak bisa membuat kunjungan. Silakan hubungi Front Office klinik.']);
        }

        // Kunjungan aktif dengan tujuan yang sama dilanjutkan; tujuan lain membuat kunjungan kedua.
        $openVisit = $this->openVisitToday($purpose);

        // Foto wajah wajib diambil dulu, kecuali perangkat pasien tidak punya kamera (foto lalu diambil Front Office).
        if ($openVisit === null && ! $request->boolean('skip_photo') && ! PatientPhoto::takenTodayFor($this->patient->id())) {
            throw ValidationException::withMessages(['photo' => 'Ambil foto wajah terlebih dahulu sebelum memilih tujuan kunjungan.']);
        }

        $visit = $openVisit ?? PatientVisit::create([
            ...$this->patient->visitSnapshot(),
            'source' => PatientVisit::SOURCE_PORTAL,
            'purpose' => $purpose,
            'status' => VisitStatus::WaitingConsent,
            'visit_date' => today(),
        ]);

        return $this->continueVisit($visit);
    }

    private function openVisitToday(?VisitPurpose $purpose = null): ?PatientVisit
    {
        return PatientVisit::query()
            ->where('patient_id', $this->patient->id())
            ->when($purpose, fn ($query) => $query->where('purpose', $purpose))
            ->whereDate('visit_date', today())
            ->whereNotIn('status', VisitStatus::closed())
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
