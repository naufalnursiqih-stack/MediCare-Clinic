<?php

namespace App\Http\Controllers\Cms;

use App\Models\ArchivedCompany;
use App\Models\PatientLoginIdentity;
use App\Models\TrashedPatient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master data pasien untuk petugas klinik (CMS Patients).
 */
class PatientController extends CmsController
{
    /** Nilai pilihan perusahaan untuk perusahaan non-MOU (input manual). */
    private const OTHER_COMPANY = 'Lainnya';

    /**
     * GET /api/v1/cms/patients
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request, ['search', 'companyId', 'page']);

        // Pasien di Sampah disembunyikan. Tanpa sampah: halaman dari backend apa adanya.
        // Dengan sampah: semua halaman diambil lalu dipotong di sini, agar halaman 1 tidak kosong
        // hanya karena 15 pasien terbarunya ada di Sampah.
        $page = TrashedPatient::query()->exists()
            ? $this->visiblePatientsPage($filters)
            : $this->api->get('cms/patients', [...$filters, 'limit' => self::PER_PAGE])->paginated();

        // Pasien yang terlihat di CMS bisa login portal dengan NIK / No. HP.
        PatientLoginIdentity::rememberMany($page['items'] ?? []);

        return Inertia::render('cms/patients/index', [
            'patients' => $page,
            'filters' => $filters,
            'companies' => Inertia::defer(fn () => $this->companyOptions()),
        ]);
    }

    /**
     * GET /api/v1/cms/patients/{id}
     */
    public function show(int $patient): Response
    {
        abort_if(TrashedPatient::isTrashed($patient), 404, 'Pasien ini ada di Sampah Pasien.');

        $record = $this->api->get("cms/patients/{$patient}")->array();
        PatientLoginIdentity::rememberPatient($record);

        return Inertia::render('cms/patients/show', [
            'patient' => $record,
        ]);
    }

    public function edit(Request $request, int $patient): Response
    {
        abort_if(TrashedPatient::isTrashed($patient), 404, 'Pasien ini ada di Sampah Pasien.');

        return Inertia::render('cms/patients/form', [
            'patient' => $this->api->get("cms/patients/{$patient}")->array(),
            'companies' => $this->companyOptions(),
            // FO-1: dibuka dari Pendaftaran FO → setelah disimpan kembali ke pendaftaran pasien ini.
            'returnTo' => $request->query('kembali') === 'pendaftaran' ? 'pendaftaran' : null,
        ]);
    }

    /**
     * PATCH /api/v1/cms/patients/{id}
     */
    public function update(Request $request, int $patient): RedirectResponse
    {
        $data = $request->validate([
            'nik' => ['required', 'digits:16'],
            'fullName' => ['required', 'string', 'min:3'],
            'phone' => ['required', 'string'],
            'address' => ['required', 'string'],
            ...$this->companyRules(),
            'position' => ['nullable', 'string'],
        ]);

        $response = $this->api->patch("cms/patients/{$patient}", [
            ...collect($data)->except(['companySelection', 'companyNameOther'])->all(),
            ...$this->companyPayload($data),
        ]);

        // NIK / No. HP baru langsung bisa dipakai login portal.
        PatientLoginIdentity::remember(null, $data['nik'], $data['phone'], $patient);
        PatientLoginIdentity::rememberPatient($response->array());

        Inertia::flash('success', $response->message ?: 'Data pasien diperbarui.');

        if ($request->input('returnTo') === 'pendaftaran') {
            return to_route('cms.front-office.registration', ['patient' => $patient]);
        }

        return to_route('cms.patients.show', $patient);
    }

    /**
     * Daftar perusahaan untuk dropdown (GET /api/v1/companies).
     *
     * @return array<int, array<string, mixed>>
     */
    private function companyOptions(): array
    {
        return ArchivedCompany::withoutArchived(rescue(fn () => $this->api->cachedGet('companies', ['limit' => 100, 'status' => 'ACTIVE'])->array(), [], false));
    }

    /**
     * Satu halaman daftar pasien tanpa pasien di Sampah.
     *
     * @param  array<string, mixed>  $filters
     * @return array{items: array<int, array<string, mixed>>, meta: array{page: int, limit: int, total: int, totalPages: int}}
     */
    private function visiblePatientsPage(array $filters): array
    {
        $all = [];
        $backendPage = 1;

        do {
            $response = $this->api->get('cms/patients', [...$filters, 'page' => $backendPage, 'limit' => 100])->paginated();
            $all = [...$all, ...TrashedPatient::withoutTrashed($response['items'])];
            $backendPage++;
        } while ($backendPage <= $response['meta']['totalPages'] && $backendPage <= 50);

        $total = count($all);
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, (int) ($filters['page'] ?? 1)), $totalPages);

        return [
            'items' => array_slice($all, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'meta' => ['page' => $page, 'limit' => self::PER_PAGE, 'total' => $total, 'totalPages' => $totalPages],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function companyRules(): array
    {
        return [
            'companySelection' => ['nullable', 'string'],
            'companyNameOther' => ['required_if:companySelection,'.self::OTHER_COMPANY, 'nullable', 'string'],
        ];
    }

    /**
     * Pilihan dropdown → `companyId` (perusahaan terdaftar) atau `companyName` (non-MOU).
     *
     * @param  array<string, mixed>  $data
     * @return array{companyId: int|null, companyName: string|null}
     */
    private function companyPayload(array $data): array
    {
        $selection = $data['companySelection'] ?? null;

        return match (true) {
            $selection === self::OTHER_COMPANY => ['companyId' => null, 'companyName' => $data['companyNameOther']],
            is_numeric($selection) => ['companyId' => (int) $selection, 'companyName' => null],
            default => ['companyId' => null, 'companyName' => null],
        };
    }
}
