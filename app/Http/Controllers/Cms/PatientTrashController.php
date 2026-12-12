<?php

namespace App\Http\Controllers\Cms;

use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Models\TrashedPatient;
use App\Services\Clinic\DataCleanup;
use App\Services\Meidac\MeidacApi;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sampah Pasien (Super User). Backend MEIDAC tidak punya hapus pasien, jadi:
 * - Pindahkan ke Sampah: pasien disembunyikan dari daftar, pencarian, dan pendaftaran.
 * - Pulihkan: pasien tampil lagi.
 * - Hapus permanen: riwayat kunjungan & transaksinya di aplikasi ini dihapus (untuk data uji/ganda),
 *   lalu NIK pasien di backend diganti NIK penanda + nama diberi "[DIHAPUS]" agar NIK bisa dipakai daftar lagi.
 *   NIK asli dicatat di aplikasi. Email akun portal lama tetap terpakai sampai backend punya hapus pasien.
 */
class PatientTrashController extends CmsController
{
    /** Kata yang wajib diketik untuk hapus permanen. */
    public const CONFIRM_WORD = 'HAPUS';

    public function __construct(MeidacApi $api, private readonly DataCleanup $cleanup)
    {
        parent::__construct($api);
    }

    public function index(): Response
    {
        // Yang sudah dihapus permanen tidak ditampilkan lagi; catatannya hanya penanda agar pasien tetap tersembunyi.
        $trashed = TrashedPatient::query()->whereNull('purged_at')->latest()->get();
        $visitCounts = PatientVisit::query()
            ->whereIn('patient_id', $trashed->pluck('patient_id'))
            ->selectRaw('patient_id, count(*) as total, sum(case when company_invoice_id is null then 0 else 1 end) as invoiced')
            ->groupBy('patient_id')
            ->get()
            ->keyBy('patient_id');

        return Inertia::render('cms/patients/trash', [
            'patients' => $trashed->map(fn (TrashedPatient $patient) => [
                'patientId' => $patient->patient_id,
                'name' => $patient->name,
                'medicalRecordNumber' => $patient->medical_record_number,
                'reason' => $patient->reason,
                'trashedBy' => $patient->trashed_by,
                'trashedAt' => $patient->created_at->toIso8601String(),
                'purgedAt' => $patient->purged_at?->toIso8601String(),
                'visits' => (int) ($visitCounts[$patient->patient_id]->total ?? 0),
                'invoicedVisits' => (int) ($visitCounts[$patient->patient_id]->invoiced ?? 0),
            ]),
            'confirmWord' => self::CONFIRM_WORD,
            'nikToRelease' => TrashedPatient::query()->whereNotNull('purged_at')->whereNull('nik_released_at')->count(),
        ]);
    }

    public function store(Request $request, int $patient, ApiSession $session): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], [
            'reason.required' => 'Isi alasan memindahkan pasien ke sampah.',
        ]);

        if (TrashedPatient::isTrashed($patient)) {
            return to_route('cms.patients.trash');
        }

        $active = PatientVisit::query()
            ->where('patient_id', $patient)
            ->whereDate('visit_date', today())
            ->whereNotIn('status', VisitStatus::closed())
            ->exists();

        if ($active) {
            Inertia::flash('error', 'Pasien masih punya kunjungan aktif hari ini. Selesaikan atau batalkan kunjungannya terlebih dahulu.');

            return to_route('cms.patients.show', $patient);
        }

        $current = $this->api->get("cms/patients/{$patient}")->array();

        TrashedPatient::query()->create([
            'patient_id' => $patient,
            'name' => $current['fullName'] ?? $current['name'] ?? null,
            'medical_record_number' => $current['medicalRecordNumber'] ?? null,
            'reason' => $data['reason'],
            'trashed_by' => $session->name('cms'),
        ]);

        Inertia::flash('success', ($current['fullName'] ?? 'Pasien').' dipindahkan ke Sampah. Bisa dipulihkan dari menu Sampah Pasien.');

        return to_route('cms.patients.index');
    }

    public function restore(int $patient): RedirectResponse
    {
        $trashed = TrashedPatient::query()->where('patient_id', $patient)->whereNull('purged_at')->firstOrFail();
        $trashed->delete();
        Inertia::flash('success', "{$trashed->name} dipulihkan dan tampil lagi di daftar pasien.");

        return to_route('cms.patients.trash');
    }

    public function destroy(Request $request, int $patient, ApiSession $session): RedirectResponse
    {
        $trashed = TrashedPatient::query()->where('patient_id', $patient)->whereNull('purged_at')->firstOrFail();

        if ($request->input('confirm') !== self::CONFIRM_WORD) {
            Inertia::flash('error', 'Hapus permanen dibatalkan: ketik '.self::CONFIRM_WORD.' (huruf besar) untuk melanjutkan.');

            return to_route('cms.patients.trash');
        }

        try {
            $result = $this->cleanup->purgePatient($patient);
        } catch (ValidationException $exception) {
            Inertia::flash('error', $exception->validator->errors()->first());

            return to_route('cms.patients.trash');
        }

        $trashed->update(['purged_at' => now(), 'purged_by' => $session->name('cms')]);
        $released = $this->releaseNik($trashed);

        Inertia::flash($released ? 'success' : 'error', "{$trashed->name} dihapus permanen ({$result['visits']} kunjungan) dan tidak akan muncul lagi di aplikasi."
            .($released ? ' NIK-nya bisa dipakai untuk mendaftar lagi.' : ' NIK-nya belum bisa dilepas dari backend ('.($this->lastReleaseError ?? 'tanpa pesan').'); coba "Lepaskan NIK" di halaman Sampah.'));

        return to_route('cms.patients.trash');
    }

    /**
     * Lepaskan NIK semua pasien yang sudah dihapus permanen tetapi NIK-nya masih terpakai di backend.
     */
    public function releaseNiks(): RedirectResponse
    {
        $pending = TrashedPatient::query()->whereNotNull('purged_at')->whereNull('nik_released_at')->get();
        $released = $pending->filter(fn (TrashedPatient $trashed) => $this->releaseNik($trashed))->count();
        $failed = $pending->count() - $released;

        Inertia::flash($failed === 0 ? 'success' : 'error', "NIK {$released} pasien terhapus dilepas dan bisa dipakai daftar lagi.".($failed > 0 ? " {$failed} gagal: ".($this->lastReleaseError ?? 'tanpa pesan').'.' : ''));

        return to_route('cms.patients.trash');
    }

    /**
     * Ganti NIK pasien di backend dengan NIK penanda dan tandai namanya; NIK asli disimpan di sini.
     */
    private function releaseNik(TrashedPatient $trashed): bool
    {
        $placeholder = TrashedPatient::placeholderNik($trashed->patient_id);

        try {
            $current = $this->api->get("cms/patients/{$trashed->patient_id}")->array();
            $nik = (string) ($current['nik'] ?? '');

            if ($nik !== $placeholder) {
                $name = (string) ($current['fullName'] ?? $trashed->name ?? 'Pasien');
                $employment = is_array($current['currentEmployment'] ?? null) ? $current['currentEmployment'] : [];

                $this->api->patch("cms/patients/{$trashed->patient_id}", [
                    'nik' => $placeholder,
                    'fullName' => str_starts_with($name, '[DIHAPUS]') ? $name : '[DIHAPUS] '.$name,
                    'phone' => $current['phone'] ?? '-',
                    'address' => $current['address'] ?? '-',
                    'companyId' => $employment['companyId'] ?? null,
                    'companyName' => isset($employment['companyId']) ? null : ($employment['companyName'] ?? null),
                    'position' => $employment['position'] ?? null,
                ]);
            }

            $trashed->update(['original_nik' => $trashed->original_nik ?? ($nik !== $placeholder ? $nik : null), 'nik_released_at' => now()]);

            return true;
        } catch (\Throwable $exception) {
            // Pesan backend ditampilkan agar penyebab penolakan (mis. validasi NIK) terlihat.
            $this->lastReleaseError = $exception->getMessage();

            return false;
        }
    }

    /** Pesan backend terakhir saat melepas NIK gagal. */
    private ?string $lastReleaseError = null;
}
