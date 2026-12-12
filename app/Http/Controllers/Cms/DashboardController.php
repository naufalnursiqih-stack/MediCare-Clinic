<?php

namespace App\Http\Controllers\Cms;

use App\Enums\StaffRole;
use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\ArchivedCompany;
use App\Models\ArchivedMcuPackage;
use App\Models\PatientVisit;
use App\Models\TrashedPatient;
use App\Services\Clinic\PatientBoard;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use App\Support\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends CmsController
{
    /**
     * Ringkasan: akun aktif (GET auth/cms/me), status backend (GET health),
     * dan jumlah data master (meta.total dari tiap daftar).
     *
     * Halaman langsung tampil memakai data akun dari session; 6 request ke backend
     * dijalankan paralel di belakang (deferred) sehingga total tunggu ±1 request.
     */
    public function index(ApiSession $session, PatientBoard $board): Response|RedirectResponse
    {
        $role = app(StaffAccess::class)->role();

        abort_if($role === null, 403, 'Role akun Anda belum dipetakan ke menu CMS. Hubungi Super User.');

        // Front Office & Poli MCU langsung ke berandanya masing-masing.
        if ($role !== StaffRole::SuperUser) {
            return to_route($role->homeRoute());
        }

        $overview = null;
        $loadOverview = function () use (&$overview, $session) {
            return $overview ??= $this->overview($session);
        };

        return Inertia::render('cms/dashboard', [
            'board' => $board->toArray(),
            'user' => $session->user('cms') ?? [],
            'today' => $this->today(),
            'account' => Inertia::defer(fn () => $loadOverview()['account']),
            'health' => Inertia::defer(fn () => $loadOverview()['health']),
            'stats' => Inertia::defer(fn () => $loadOverview()['stats']),
        ]);
    }

    /**
     * Ringkasan pasien hari ini (semua tujuan kunjungan). Daftarnya tampil di papan antrean beranda.
     *
     * @return array{stats: array<string, int>}
     */
    private function today(): array
    {
        $visits = PatientVisit::query()->queuedToday()->get(['purpose', 'status']);

        return [
            'stats' => [
                'registered' => $visits->count(),
                'mcu' => $visits->where('purpose', VisitPurpose::Mcu)->count(),
                'general' => $visits->whereIn('purpose', VisitPurpose::seenByGeneralDoctor())->count(),
                'waiting' => $visits->where('status', VisitStatus::Waiting)->count(),
                'inProgress' => $visits->where('status', VisitStatus::InProgress)->count(),
                'done' => $visits->where('status', VisitStatus::Done)->count(),
                'waitingVerification' => PatientVisit::query()
                    ->whereDate('visit_date', today())
                    ->where('status', VisitStatus::WaitingRegistration)
                    ->count(),
            ],
        ];
    }

    /**
     * Unduh spesifikasi OpenAPI dari backend (GET /api/v1/docs/openapi.yaml).
     */
    public function openApi(): HttpResponse
    {
        return response($this->api->raw('docs/openapi.yaml'), 200, [
            'Content-Type' => 'application/yaml',
            'Content-Disposition' => 'attachment; filename="openapi-phase1.yaml"',
        ]);
    }

    /**
     * @return array{account: array<string, mixed>|null, health: array<string, mixed>|null, stats: array<string, int|null>}
     */
    private function overview(ApiSession $session): array
    {
        $responses = $this->api->getMany([
            'account' => 'auth/cms/me',
            'health' => 'health',
            'patients' => ['cms/patients', ['limit' => 1]],
            'companies' => ['companies', ['limit' => 1]],
            'mcuPackages' => ['mcu-packages', ['limit' => 1]],
            'examinations' => ['examinations', ['limit' => 1]],
        ]);

        if ($responses['account'] instanceof MeidacApiException && $responses['account']->isUnauthorized()) {
            throw $responses['account'];
        }

        $data = fn (string $key) => $responses[$key] instanceof MeidacApiException ? null : $responses[$key]->array();
        $total = fn (string $key) => $responses[$key] instanceof MeidacApiException ? null : $responses[$key]->paginated()['meta']['total'];

        if ($account = $data('account')) {
            $session->updateUser('cms', [...($session->user('cms') ?? []), ...$account]);
        }

        return [
            'account' => $account,
            'health' => $data('health'),
            'stats' => [
                // Data yang dihapus di aplikasi ini masih tercatat di backend: dikurangkan agar sama dengan daftar.
                'patients' => self::minus($total('patients'), TrashedPatient::query()->count()),
                'companies' => self::minus($total('companies'), ArchivedCompany::query()->count()),
                'mcuPackages' => self::minus($total('mcuPackages'), ArchivedMcuPackage::query()->count()),
                'examinations' => $total('examinations'),
            ],
        ];
    }

    private static function minus(?int $total, int $hidden): ?int
    {
        return $total === null ? null : max(0, $total - $hidden);
    }
}
