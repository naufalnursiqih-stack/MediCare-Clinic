<?php

namespace App\Http\Controllers\Cms;

use App\Services\Mcu\PackageCodeGenerator;
use App\Services\Meidac\MeidacApi;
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

    public function __construct(MeidacApi $api, private readonly PackageCodeGenerator $codes)
    {
        parent::__construct($api);
    }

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
        $existingCodes = $this->codes->existingCodes();

        return Inertia::render('cms/mcu-packages/form', [
            'package' => null,
            'tree' => $this->examinationTree(),
            'suggestedCode' => $this->codes->next($existingCodes),
            'usedCodes' => $existingCodes,
        ]);
    }

    /**
     * POST /api/v1/mcu-packages (data paket + examinationIds sekaligus)
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->packageRules($this->codes->existingCodes()),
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
        $mcuPackage = $this->api->get("mcu-packages/{$package}")->array();

        return Inertia::render('cms/mcu-packages/form', [
            'package' => $mcuPackage,
            'tree' => $this->examinationTree($package),
            'suggestedCode' => null,
            'usedCodes' => $this->codesExcept($mcuPackage['code'] ?? null),
        ]);
    }

    /**
     * PATCH /api/v1/mcu-packages/{id} — backend otomatis menaikkan versi & mencatat histori harga.
     */
    public function update(Request $request, int $package): RedirectResponse
    {
        $current = $this->api->get("mcu-packages/{$package}")->array();
        $data = $request->validate($this->packageRules($this->codesExcept($current['code'] ?? null)));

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
     * Kode yang sudah dipakai paket lain (kode paket yang sedang diubah tidak dihitung).
     *
     * @return array<int, string>
     */
    private function codesExcept(?string $ownCode): array
    {
        return array_values(array_diff($this->codes->existingCodes(), [strtoupper(trim((string) $ownCode))]));
    }

    /**
     * @param  array<int, string>  $usedCodes
     * @return array<string, array<int, mixed>>
     */
    private function packageRules(array $usedCodes): array
    {
        return [
            'code' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, \Closure $fail) use ($usedCodes) {
                if (in_array(strtoupper(trim((string) $value)), $usedCodes, true)) {
                    $fail('Kode paket sudah terpakai. Gunakan kode lain.');
                }
            }],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'changeReason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
