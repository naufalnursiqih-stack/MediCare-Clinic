<?php

namespace App\Http\Controllers\Cms;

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

        return Inertia::render('cms/patients/index', [
            'patients' => $this->api->get('cms/patients', [...$filters, 'limit' => self::PER_PAGE])->paginated(),
            'filters' => $filters,
            'companies' => Inertia::defer(fn () => $this->companyOptions()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cms/patients/form', [
            'patient' => null,
            'companies' => $this->companyOptions(),
        ]);
    }

    /**
     * POST /api/v1/cms/patients
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fullName' => ['required', 'string', 'min:3'],
            'nik' => ['required', 'digits:16'],
            'birthPlace' => ['required', 'string'],
            'birthDate' => ['required', 'date', 'before_or_equal:today'],
            'gender' => ['required', 'in:L,P'],
            'nationality' => ['nullable', 'string'],
            'address' => ['required', 'string'],
            'provinceId' => ['required', 'string'],
            'provinceName' => ['required', 'string'],
            'regencyId' => ['required', 'string'],
            'regencyName' => ['required', 'string'],
            'districtId' => ['required', 'string'],
            'districtName' => ['required', 'string'],
            'villageId' => ['required', 'string'],
            'villageName' => ['required', 'string'],
            'phone' => ['required', 'string'],
            ...$this->companyRules(),
            'position' => ['nullable', 'string'],
            'createAccount' => ['boolean'],
            'email' => ['required_if_accepted:createAccount', 'nullable', 'email'],
            'password' => ['required_if_accepted:createAccount', 'nullable', 'string', 'min:8'],
        ]);

        $response = $this->api->post('cms/patients', [
            ...collect($data)->except(['companySelection', 'companyNameOther'])->all(),
            ...$this->companyPayload($data),
            'nationality' => $data['nationality'] ?? 'Indonesia',
            'createAccount' => (bool) ($data['createAccount'] ?? false),
        ]);

        Inertia::flash('success', $response->message ?: 'Pasien berhasil ditambahkan.');
        $id = $response->array()['id'] ?? null;

        return $id ? to_route('cms.patients.show', $id) : to_route('cms.patients.index');
    }

    /**
     * GET /api/v1/cms/patients/{id}
     */
    public function show(int $patient): Response
    {
        return Inertia::render('cms/patients/show', [
            'patient' => $this->api->get("cms/patients/{$patient}")->array(),
        ]);
    }

    public function edit(int $patient): Response
    {
        return Inertia::render('cms/patients/form', [
            'patient' => $this->api->get("cms/patients/{$patient}")->array(),
            'companies' => $this->companyOptions(),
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

        Inertia::flash('success', $response->message ?: 'Data pasien diperbarui.');

        return to_route('cms.patients.show', $patient);
    }

    /**
     * Daftar perusahaan untuk dropdown (GET /api/v1/companies).
     *
     * @return array<int, array<string, mixed>>
     */
    private function companyOptions(): array
    {
        return rescue(fn () => $this->api->cachedGet('companies', ['limit' => 100, 'status' => 'ACTIVE'])->array(), [], false);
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
