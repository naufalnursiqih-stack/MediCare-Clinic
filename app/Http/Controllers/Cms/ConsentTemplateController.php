<?php

namespace App\Http\Controllers\Cms;

use App\Models\ArchivedCompany;
use App\Models\ConsentTemplate;
use App\Models\VisitConsent;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master Consent (Super User): isi dokumen persetujuan pasien, berlaku untuk MCU / Pelayanan Umum,
 * umum atau khusus perusahaan tertentu (mis. surat pernyataan owner untuk kontraktornya).
 *
 * Mengubah isi selalu membuat versi baru; versi lama tetap tersimpan karena dirujuk persetujuan pasien.
 */
class ConsentTemplateController extends CmsController
{
    public function index(): Response
    {
        $usage = VisitConsent::query()->selectRaw('consent_template_id, COUNT(*) as total')->groupBy('consent_template_id')->pluck('total', 'consent_template_id');

        return Inertia::render('cms/consents/index', [
            'templates' => ConsentTemplate::latestVersions()->map(fn (ConsentTemplate $template) => [
                ...$this->present($template),
                'signedCount' => (int) ($usage[$template->id] ?? 0),
            ]),
            'companies' => Inertia::defer(fn () => $this->companyOptions()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cms/consents/form', [
            'template' => null,
            'companies' => $this->companyOptions(),
        ]);
    }

    public function store(Request $request, ApiSession $session): RedirectResponse
    {
        $data = $this->validated($request, isNew: true);

        ConsentTemplate::create([...$data, 'version' => 1, 'status' => 'ACTIVE', 'created_by' => $session->name('cms')]);
        Inertia::flash('success', 'Dokumen persetujuan ditambahkan.');

        return to_route('cms.consents.index');
    }

    public function edit(string $consent): Response
    {
        $template = ConsentTemplate::latest($consent);
        abort_if($template === null, 404);

        return Inertia::render('cms/consents/form', [
            'template' => $this->present($template),
            'versions' => ConsentTemplate::query()->where('key', $consent)->orderByDesc('version')->get()
                ->map(fn (ConsentTemplate $version) => ['version' => $version->version, 'createdAt' => $version->created_at->toIso8601String(), 'createdBy' => $version->created_by]),
            'companies' => $this->companyOptions(),
        ]);
    }

    /**
     * Simpan perubahan sebagai versi baru.
     */
    public function update(Request $request, string $consent, ApiSession $session): RedirectResponse
    {
        $current = ConsentTemplate::latest($consent);
        abort_if($current === null, 404);

        $data = $this->validated($request, isNew: false);

        ConsentTemplate::create([
            ...$data,
            'key' => $current->key,
            'version' => $current->version + 1,
            'status' => $current->status,
            'created_by' => $session->name('cms'),
        ]);

        Inertia::flash('success', "Versi {$current->version} diganti versi ".($current->version + 1).'. Persetujuan yang sudah ditandatangani tetap merujuk versi lama.');

        return to_route('cms.consents.index');
    }

    public function updateStatus(Request $request, string $consent): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])]]);
        $template = ConsentTemplate::latest($consent);
        abort_if($template === null, 404);

        $template->update(['status' => $data['status']]);
        Inertia::flash('success', 'Status dokumen persetujuan diperbarui.');

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $isNew): array
    {
        $data = $request->validate([
            ...($isNew ? ['key' => ['required', 'string', 'regex:/^[a-z0-9-]{2,30}$/', Rule::unique('consent_templates', 'key')]] : []),
            'purposes' => ['required', 'array', 'min:1'],
            'purposes.*' => [Rule::in(['MCU', 'GENERAL'])],
            'company_ids' => ['nullable', 'array'],
            'company_ids.*' => ['integer'],
            'is_required' => ['boolean'],
            'frequency' => ['required', Rule::in(ConsentTemplate::FREQUENCIES)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'content.shortTitle' => ['required', 'string', 'max:120'],
            'content.pageTitle' => ['required', 'string', 'max:160'],
            'content.documentTitle' => ['required', 'string', 'max:200'],
            'content.letterTitle' => ['nullable', 'string', 'max:200'],
            'content.label' => ['nullable', 'string', 'max:60'],
            'content.summary' => ['required', 'string', 'max:300'],
            'content.intro' => ['nullable', 'string', 'max:500'],
            'content.preamble' => ['nullable', 'string', 'max:2000'],
            'content.clauses' => ['required', 'array', 'min:1'],
            'content.clauses.*' => ['required', 'string', 'max:3000'],
            'content.numbered' => ['boolean'],
            'content.closing' => ['nullable', 'string', 'max:1000'],
            'content.note' => ['nullable', 'string', 'max:500'],
        ], [
            'key.regex' => 'Kode hanya huruf kecil, angka, dan tanda hubung (2–30 karakter).',
            'key.unique' => 'Kode dokumen sudah dipakai.',
            'purposes.required' => 'Pilih minimal satu jenis kunjungan.',
            'content.clauses.required' => 'Isi minimal satu butir pernyataan.',
        ]);

        $companyIds = array_values(array_unique(array_map('intval', $data['company_ids'] ?? [])));

        return [
            ...($isNew ? ['key' => $data['key']] : []),
            'purposes' => array_values($data['purposes']),
            'company_ids' => $companyIds === [] ? null : $companyIds,
            'is_required' => (bool) ($data['is_required'] ?? true),
            'frequency' => $data['frequency'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'content' => [
                'label' => $data['content']['label'] ?? 'DOKUMEN PERSETUJUAN',
                'pageTitle' => $data['content']['pageTitle'],
                'documentTitle' => $data['content']['documentTitle'],
                'letterTitle' => $data['content']['letterTitle'] ?? null,
                'shortTitle' => $data['content']['shortTitle'],
                'summary' => $data['content']['summary'],
                'intro' => $data['content']['intro'] ?? 'Silakan baca seluruh pernyataan berikut sebelum memberikan persetujuan.',
                'preamble' => $data['content']['preamble'] ?? null,
                'clauses' => array_values(array_filter(array_map('trim', $data['content']['clauses']))),
                'numbered' => (bool) ($data['content']['numbered'] ?? true),
                'closing' => $data['content']['closing'] ?? null,
                'note' => $data['content']['note'] ?? null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ConsentTemplate $template): array
    {
        return [
            'id' => $template->id,
            'key' => $template->key,
            'version' => $template->version,
            'purposes' => $template->purposes,
            'companyIds' => $template->company_ids ?? [],
            'isRequired' => $template->is_required,
            'frequency' => $template->frequency,
            'sortOrder' => $template->sort_order,
            'content' => $template->content,
            'status' => $template->status,
            'createdBy' => $template->created_by,
            'updatedAt' => $template->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function companyOptions(): array
    {
        $companies = ArchivedCompany::withoutArchived(rescue(fn () => $this->api->cachedGet('companies', ['limit' => 100])->array(), [], false));

        return collect($companies)
            ->filter(fn ($company) => is_array($company) && isset($company['id']))
            ->map(fn (array $company) => ['id' => (int) $company['id'], 'name' => (string) ($company['name'] ?? 'Perusahaan #'.$company['id'])])
            ->values()
            ->all();
    }
}
