<?php

namespace App\Http\Controllers\Cms;

use App\Services\Meidac\ExaminationTree;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master paket MCU: data paket, checklist item pemeriksaan, harga, status, histori harga.
 */
class McuPackageController extends CmsController
{
    private const STATUSES = ['DRAFT', 'ACTIVE', 'INACTIVE'];

    /**
     * GET /api/v1/mcu-packages
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request, ['search', 'status', 'page']);

        return Inertia::render('cms/mcu-packages/index', [
            'packages' => $this->api->get('mcu-packages', [...$filters, 'limit' => self::PER_PAGE])->paginated(),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cms/mcu-packages/form', [
            'package' => null,
            'tree' => $this->examinationTree(),
        ]);
    }

    /**
     * POST /api/v1/mcu-packages (data paket + examinationIds sekaligus)
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->packageRules(),
            'effectiveFrom' => ['nullable', 'date'],
            'examinationIds' => ['array'],
            'examinationIds.*' => ['integer'],
        ]);

        $response = $this->api->post('mcu-packages', $this->castNumbers($data));
        Inertia::flash('success', $response->message ?: 'Paket MCU berhasil dibuat.');

        $id = $response->array()['id'] ?? null;

        return $id ? to_route('cms.mcu-packages.show', $id) : to_route('cms.mcu-packages.index');
    }

    /**
     * GET /api/v1/mcu-packages/{id} + GET /api/v1/mcu-packages/{id}/price-histories
     */
    public function show(int $package): Response
    {
        return Inertia::render('cms/mcu-packages/show', [
            'package' => $this->api->get("mcu-packages/{$package}")->array(),
            // Checklist & riwayat harga dimuat setelah halaman tampil.
            'tree' => Inertia::defer(fn () => $this->examinationTree($package)),
            'priceHistories' => Inertia::defer(fn () => rescue(fn () => $this->api->get("mcu-packages/{$package}/price-histories")->array(), null, false)),
        ]);
    }

    public function edit(int $package): Response
    {
        return Inertia::render('cms/mcu-packages/form', [
            'package' => $this->api->get("mcu-packages/{$package}")->array(),
            'tree' => $this->examinationTree($package),
        ]);
    }

    /**
     * PATCH /api/v1/mcu-packages/{id} — backend otomatis menaikkan versi & mencatat histori harga.
     */
    public function update(Request $request, int $package): RedirectResponse
    {
        $data = $request->validate($this->packageRules());

        $response = $this->api->patch("mcu-packages/{$package}", $this->castNumbers($data));
        Inertia::flash('success', $response->message ?: 'Paket MCU berhasil diperbarui.');

        return to_route('cms.mcu-packages.show', $package);
    }

    /**
     * PUT /api/v1/mcu-packages/{id}/examinations — sinkronisasi checklist item.
     */
    public function syncExaminations(Request $request, int $package): RedirectResponse
    {
        $data = $request->validate([
            'examinationIds' => ['present', 'array'],
            'examinationIds.*' => ['integer'],
            'changeReason' => ['nullable', 'string', 'max:255'],
        ]);

        $response = $this->api->put("mcu-packages/{$package}/examinations", $this->castNumbers($data));
        Inertia::flash('success', $response->message ?: 'Checklist pemeriksaan diperbarui.');

        return to_route('cms.mcu-packages.show', $package);
    }

    /**
     * PATCH /api/v1/mcu-packages/{id}/status
     */
    public function updateStatus(Request $request, int $package): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        $response = $this->api->patch("mcu-packages/{$package}/status", $data);
        Inertia::flash('success', $response->message ?: 'Status paket diperbarui.');

        return back();
    }

    /**
     * Form HTML mengirim angka sebagai teks; backend mengharapkan tipe angka.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function castNumbers(array $data): array
    {
        if (array_key_exists('price', $data)) {
            $data['price'] = (float) $data['price'];
        }

        if (array_key_exists('examinationIds', $data)) {
            $data['examinationIds'] = array_map('intval', $data['examinationIds'] ?? []);
        }

        return $data;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function packageRules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'changeReason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
