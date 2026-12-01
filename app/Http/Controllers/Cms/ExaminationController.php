<?php

namespace App\Http\Controllers\Cms;

use App\Services\Meidac\ExaminationTree;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master item pemeriksaan (Master Examinations).
 */
class ExaminationController extends CmsController
{
    private const STATUSES = ['ACTIVE', 'INACTIVE'];

    /**
     * GET /api/v1/examinations
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request, ['search', 'status', 'categoryId', 'unit', 'sortBy', 'sortOrder', 'page']);

        return Inertia::render('cms/examinations/index', [
            'examinations' => $this->api->get('examinations', [...$filters, 'limit' => self::PER_PAGE])->paginated(),
            'filters' => $filters,
            'categories' => Inertia::defer(fn () => rescue(fn () => ExaminationTree::categories($this->examinationTree(status: 'ALL')), [], false)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cms/examinations/form', [
            'examination' => null,
            'categories' => ExaminationTree::categories($this->examinationTree(status: 'ALL')),
        ]);
    }

    /**
     * POST /api/v1/examinations
     */
    public function store(Request $request): RedirectResponse
    {
        $response = $this->api->post('examinations', $this->validated($request));
        Inertia::flash('success', $response->message ?: 'Item pemeriksaan berhasil ditambahkan.');

        return to_route('cms.examinations.index');
    }

    /**
     * GET /api/v1/examinations/{id}
     */
    public function edit(int $examination): Response
    {
        return Inertia::render('cms/examinations/form', [
            'examination' => $this->api->get("examinations/{$examination}")->array(),
            'categories' => ExaminationTree::categories($this->examinationTree(status: 'ALL')),
        ]);
    }

    /**
     * PATCH /api/v1/examinations/{id}
     */
    public function update(Request $request, int $examination): RedirectResponse
    {
        $response = $this->api->patch("examinations/{$examination}", $this->validated($request));
        Inertia::flash('success', $response->message ?: 'Item pemeriksaan berhasil diperbarui.');

        return to_route('cms.examinations.index');
    }

    /**
     * PATCH /api/v1/examinations/{id}/status
     */
    public function updateStatus(Request $request, int $examination): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        $response = $this->api->patch("examinations/{$examination}/status", $data);
        Inertia::flash('success', $response->message ?: 'Status pemeriksaan diperbarui.');

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'categoryId' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:50'],
            'referenceRange' => ['nullable', 'string', 'max:255'],
            'basePrice' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'sortOrder' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', Rule::in(self::STATUSES)],
        ]);

        // Form HTML mengirim angka sebagai teks; backend mengharapkan tipe angka.
        return [
            ...$data,
            'categoryId' => (int) $data['categoryId'],
            'basePrice' => (float) ($data['basePrice'] ?? 0),
            'sortOrder' => isset($data['sortOrder']) ? (int) $data['sortOrder'] : null,
        ];
    }
}
