<?php

namespace App\Http\Controllers\Cms;

use App\Models\ArchivedCompany;
use App\Models\TrashedPatient;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Perusahaan terhapus (Super User). Backend belum bisa menghapus perusahaan, jadi pasien yang
 * masih terhubung ke perusahaan terhapus dirapikan di sini: dipindah ke perusahaan aktif,
 * dijadikan pasien umum, atau (untuk data uji) dipindah ke Sampah Pasien.
 */
class ArchivedCompanyController extends CmsController
{
    public const ACTIONS = ['move', 'general', 'trash'];

    public function index(): Response
    {
        $companies = ArchivedCompany::query()->latest()->get();

        return Inertia::render('cms/companies/archived', [
            'companies' => $companies->map(fn (ArchivedCompany $company) => [
                'id' => $company->company_id,
                'code' => $company->code,
                'name' => $company->name,
                'archivedBy' => $company->archived_by,
                'archivedAt' => $company->created_at?->toIso8601String(),
                'patients' => count($this->linkedPatients($company->company_id)),
            ])->values(),
            'activeCompanies' => ArchivedCompany::withoutArchived(rescue(fn () => $this->api->cachedGet('companies', ['limit' => 100, 'status' => 'ACTIVE'])->array(), [], false)),
        ]);
    }

    /**
     * Rapikan semua pasien yang masih terhubung ke perusahaan terhapus.
     */
    public function tidy(Request $request, int $company, ApiSession $session): RedirectResponse
    {
        abort_unless(ArchivedCompany::isArchived($company), 404);

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
            'target_company_id' => ['required_if:action,move', 'nullable', 'integer'],
        ], ['target_company_id.required_if' => 'Pilih perusahaan tujuan.']);

        if ($data['action'] === 'move' && ArchivedCompany::isArchived((int) $data['target_company_id'])) {
            throw ValidationException::withMessages(['target_company_id' => 'Perusahaan tujuan sudah dihapus.']);
        }

        $patients = $this->linkedPatients($company);
        $done = 0;

        foreach ($patients as $patient) {
            $ok = (bool) rescue(function () use ($patient, $data, $session) {
                if ($data['action'] === 'trash') {
                    TrashedPatient::query()->firstOrCreate(['patient_id' => (int) $patient['id']], [
                        'name' => $patient['fullName'] ?? null,
                        'medical_record_number' => $patient['medicalRecordNumber'] ?? null,
                        'reason' => 'Perusahaan sudah dihapus (data uji)',
                        'trashed_by' => $session->name('cms'),
                    ]);

                    return true;
                }

                $employment = is_array($patient['currentEmployment'] ?? null) ? $patient['currentEmployment'] : [];
                $this->api->patch("cms/patients/{$patient['id']}", [
                    'nik' => $patient['nik'] ?? null,
                    'fullName' => $patient['fullName'] ?? null,
                    'phone' => $patient['phone'] ?? '-',
                    'address' => $patient['address'] ?? '-',
                    'companyId' => $data['action'] === 'move' ? (int) $data['target_company_id'] : null,
                    'companyName' => null,
                    'position' => $employment['position'] ?? null,
                ]);

                return true;
            }, false);

            $done += $ok ? 1 : 0;
        }

        $label = match ($data['action']) {
            'move' => 'dipindahkan ke perusahaan tujuan',
            'general' => 'dijadikan pasien umum',
            'trash' => 'dipindahkan ke Sampah Pasien',
        };
        $failed = count($patients) - $done;
        Inertia::flash($failed === 0 ? 'success' : 'error', "{$done} pasien {$label}.".($failed > 0 ? " {$failed} gagal; coba lagi." : ''));

        return to_route('cms.companies.archived');
    }

    /**
     * Pasien (tidak di Sampah) yang masih terhubung ke perusahaan ini.
     *
     * @return array<int, array<string, mixed>>
     */
    private function linkedPatients(int $companyId): array
    {
        $all = [];
        $page = 1;

        do {
            $response = rescue(fn () => $this->api->get('cms/patients', ['companyId' => $companyId, 'page' => $page, 'limit' => 100])->paginated(), null, false);

            if ($response === null) {
                break;
            }

            $all = [...$all, ...$response['items']];
            $page++;
        } while ($page <= $response['meta']['totalPages'] && $page <= 20);

        // Saring ulang: pastikan memang terhubung ke perusahaan ini (bila backend mengabaikan filter).
        $linked = array_values(array_filter($all, fn ($patient) => is_array($patient)
            && (int) ($patient['currentEmployment']['companyId'] ?? $patient['companyId'] ?? 0) === $companyId));

        return TrashedPatient::withoutTrashed($linked);
    }
}
