<?php

namespace App\Http\Controllers\Cms;

use App\Services\Meidac\MeidacApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master perusahaan mitra + penetapan paket MCU perusahaan.
 */
class CompanyController extends CmsController
{
    private const STATUSES = ['ACTIVE', 'INACTIVE', 'EXPIRED'];

    private const COOPERATION_TYPES = ['MOU', 'NON_MOU'];

    /**
     * GET /api/v1/companies
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request, ['search', 'status', 'cooperationType', 'page']);

        return Inertia::render('cms/companies/index', [
            'companies' => $this->api->get('companies', [...$filters, 'limit' => self::PER_PAGE])->paginated(),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cms/companies/form', ['company' => null]);
    }

    /**
     * POST /api/v1/companies
     */
    public function store(Request $request): RedirectResponse
    {
        $response = $this->api->post('companies', $this->validated($request));
        Inertia::flash('success', $response->message ?: 'Perusahaan berhasil ditambahkan.');

        $id = $response->array()['id'] ?? null;

        return $id ? to_route('cms.companies.show', $id) : to_route('cms.companies.index');
    }

    /**
     * GET /api/v1/companies/{id} + GET /api/v1/companies/{id}/mcu-packages
     */
    public function show(int $company): Response
    {
        // Dua request dijalankan paralel agar halaman tidak menunggu dua kali.
        $responses = $this->api->getMany([
            'company' => "companies/{$company}",
            'packages' => "companies/{$company}/mcu-packages",
        ]);

        foreach ($responses as $response) {
            if ($response instanceof MeidacApiException) {
                throw $response;
            }
        }

        return Inertia::render('cms/companies/show', [
            'company' => $responses['company']->array(),
            'companyPackages' => $responses['packages']->array(),
            'availablePackages' => Inertia::defer(fn () => rescue(
                fn () => $this->api->cachedGet('mcu-packages', ['status' => 'ACTIVE', 'limit' => 100])->array(),
                [],
                false,
            )),
        ]);
    }

    public function edit(int $company): Response
    {
        return Inertia::render('cms/companies/form', [
            'company' => $this->api->get("companies/{$company}")->array(),
        ]);
    }

    /**
     * PATCH /api/v1/companies/{id}
     */
    public function update(Request $request, int $company): RedirectResponse
    {
        $response = $this->api->patch("companies/{$company}", $this->validated($request));
        Inertia::flash('success', $response->message ?: 'Data perusahaan diperbarui.');

        return to_route('cms.companies.show', $company);
    }

    /**
     * PATCH /api/v1/companies/{id}/status
     */
    public function updateStatus(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        $response = $this->api->patch("companies/{$company}/status", $data);
        Inertia::flash('success', $response->message ?: 'Status perusahaan diperbarui.');

        return back();
    }

    /**
     * PUT /api/v1/companies/{id}/mcu-packages
     */
    public function syncPackages(Request $request, int $company): RedirectResponse
    {
        $data = $request->validate([
            'packages' => ['present', 'array'],
            'packages.*.mcuPackageId' => ['required', 'integer'],
            'packages.*.customPrice' => ['nullable', 'numeric', 'min:0'],
            'packages.*.packageCodeAlias' => ['nullable', 'string', 'max:50'],
            'packages.*.status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])],
            'packages.*.effectiveFrom' => ['nullable', 'date'],
            'packages.*.effectiveUntil' => ['nullable', 'date', 'after_or_equal:packages.*.effectiveFrom'],
        ]);

        $response = $this->api->put("companies/{$company}/mcu-packages", $data);
        Inertia::flash('success', $response->message ?: 'Paket MCU perusahaan berhasil disimpan.');

        return to_route('cms.companies.show', $company);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string'],
            'phone' => ['required', 'string', 'max:30'],
            'contactEmail' => ['required', 'email'],
            'picName' => ['nullable', 'string', 'max:255'],
            'picPhone' => ['nullable', 'string', 'max:30'],
            'cooperationType' => ['required', Rule::in(self::COOPERATION_TYPES)],
            'contractNumber' => ['nullable', 'string', 'max:100'],
            'cooperationStartDate' => ['nullable', 'date'],
            'cooperationEndDate' => ['nullable', 'date', 'after_or_equal:cooperationStartDate'],
            'cooperationNotes' => ['nullable', 'string'],
            'status' => ['required', Rule::in(self::STATUSES)],
        ]);
    }
}
