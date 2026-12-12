<?php

namespace App\Http\Controllers\Cms\FrontOffice;

use App\Enums\McuType;
use App\Enums\VisitStatus;
use App\Http\Controllers\Cms\CmsController;
use App\Models\ArchivedCompany;
use App\Models\McuBatch;
use App\Models\McuBatchParticipant;
use App\Models\PatientVisit;
use App\Services\Mcu\BatchFileReader;
use App\Services\Mcu\McuPackageCatalog;
use App\Services\Mcu\VisitRegistrar;
use App\Services\Meidac\MeidacApi;
use App\Support\ApiSession;
use App\Support\PatientSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rombongan MCU: unggah daftar karyawan perusahaan sekali, lalu check-in saat peserta datang.
 */
class BatchController extends CmsController
{
    public function __construct(
        MeidacApi $api,
        private readonly McuPackageCatalog $packages,
        private readonly VisitRegistrar $registrar,
    ) {
        parent::__construct($api);
    }

    public function index(): Response
    {
        $batches = McuBatch::query()
            ->withCount(['participants', 'participants as arrived_count' => fn ($query) => $query->whereNotNull('arrived_at')])
            ->orderByDesc('scheduled_date')
            ->limit(100)
            ->get()
            ->map(fn (McuBatch $batch) => [
                ...$this->summary($batch),
                'status' => $batch->status($batch->participants_count, $batch->arrived_count),
            ]);

        return Inertia::render('cms/front-office/batches/index', [
            'batches' => $batches,
            'companies' => Inertia::defer(fn () => ArchivedCompany::withoutArchived($this->api->cachedGet('companies', ['limit' => 100, 'status' => 'ACTIVE'])->array())),
            'mcuTypes' => collect(McuType::cases())->map(fn (McuType $type) => ['value' => $type->value, 'label' => $type->label()]),
        ]);
    }

    /**
     * Unggah file peserta → rombongan baru. Baris dengan NIK tidak valid dilewati dan dilaporkan.
     */
    public function store(Request $request, BatchFileReader $reader, ApiSession $session): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'company_name' => ['required', 'string', 'max:255'],
            'scheduled_date' => ['required', 'date', 'after_or_equal:today'],
            'mcu_type' => ['required', Rule::enum(McuType::class)],
            'pic' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], [
            'file.mimes' => 'Gunakan file CSV (di Excel: Simpan sebagai → CSV).',
        ]);

        $rows = $reader->read($request->file('file'));

        if ($rows['valid'] === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada baris peserta yang valid di file ini.']);
        }

        $batch = DB::transaction(function () use ($data, $rows, $session) {
            $batch = McuBatch::create([
                'code' => McuBatch::nextCode(Carbon::parse($data['scheduled_date'])),
                'company_id' => $data['company_id'],
                'company_name' => $data['company_name'],
                'scheduled_date' => $data['scheduled_date'],
                'mcu_type' => $data['mcu_type'],
                'pic' => $data['pic'] ?? null,
                'created_by' => $session->name('cms'),
            ]);

            $batch->participants()->createMany($rows['valid']);

            return $batch;
        });

        $skipped = count($rows['invalid']);
        Inertia::flash('success', count($rows['valid'])." peserta terdaftar di rombongan {$batch->code}".($skipped ? " · {$skipped} baris dilewati" : ''));
        Inertia::flash('skippedRows', $rows['invalid']);

        return to_route('cms.front-office.batches.show', $batch);
    }

    public function show(McuBatch $batch): Response
    {
        $batch->load('participants.visit');
        $participants = $batch->participants;
        $arrived = $participants->whereNotNull('arrived_at')->count();

        return Inertia::render('cms/front-office/batches/show', [
            'batch' => [
                ...$this->summary($batch),
                'total' => $participants->count(),
                'arrived' => $arrived,
                'status' => $batch->status($participants->count(), $arrived),
                'isToday' => $batch->scheduled_date->isToday(),
            ],
            'participants' => $participants->map(fn (McuBatchParticipant $participant) => [
                'id' => $participant->id,
                'nik' => $participant->nik,
                'name' => $participant->full_name,
                'gender' => $participant->gender,
                'age' => $participant->birth_date?->age,
                'jobPosition' => $participant->job_position,
                'workArea' => $participant->work_area,
                'arrivedAt' => $participant->arrived_at?->toIso8601String(),
                'queueNumber' => $participant->visit?->queue_number,
                'visitId' => $participant->patient_visit_id,
                'packageName' => $participant->visit?->mcu_package_name,
                'isRegisteredPatient' => $participant->visit?->patient_id !== null,
            ]),
        ]);
    }

    /**
     * Peserta datang: kunjungan MCU + nomor antrean dibuat, paket dipilih otomatis dari kontrak perusahaan.
     */
    public function checkIn(McuBatch $batch, McuBatchParticipant $participant): RedirectResponse
    {
        abort_unless($participant->mcu_batch_id === $batch->id, 404);

        if ($participant->arrived_at !== null) {
            return back();
        }

        if (! $batch->scheduled_date->isToday()) {
            throw ValidationException::withMessages(['participant' => 'Check-in hanya bisa dilakukan pada tanggal kedatangan rombongan.']);
        }

        // Peserta yang hari ini sudah punya kunjungan (mis. daftar lewat portal) tidak dibuatkan antrean kedua.
        $openVisit = PatientVisit::query()
            ->whereDate('visit_date', today())
            ->where('nik', $participant->nik)
            ->whereNotIn('status', VisitStatus::closed())
            ->latest()
            ->first();

        if ($openVisit !== null && ! in_array($openVisit->status, VisitStatus::queued(), true)) {
            throw ValidationException::withMessages(['participant' => "{$participant->full_name} sudah membuat kunjungan di portal. Verifikasi lewat menu Pendaftaran."]);
        }

        if ($openVisit !== null) {
            $participant->update(['arrived_at' => now(), 'patient_visit_id' => $openVisit->id]);
            Inertia::flash('success', "{$participant->full_name} sudah terdaftar hari ini · antrean {$openVisit->queue_number}");

            return back();
        }

        $packageOptions = $this->packages->optionsFor($batch->company_id, $participant->gender);
        $package = $packageOptions['preselect'] ? ($packageOptions['options'][0] ?? null) : null;

        if ($package === null) {
            throw ValidationException::withMessages(['package' => 'Perusahaan ini belum punya kontrak paket MCU dan belum ada paket umum yang ditandai. Daftarkan peserta lewat menu Pendaftaran.']);
        }

        $visit = $this->registrar->register($this->snapshotFor($batch, $participant), [
            'mcu_type' => $batch->mcu_type->value,
            'mcu_package_id' => $package['id'],
            'work_area' => $participant->work_area ?? 'SURFACE',
        ], PatientVisit::SOURCE_BATCH);

        $participant->update(['arrived_at' => now(), 'patient_visit_id' => $visit->id]);
        Inertia::flash('success', "{$participant->full_name} hadir · antrean {$visit->queue_number}");

        return back();
    }

    /**
     * Template file peserta (CSV, bisa dibuka & diisi di Excel).
     */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $output = fopen('php://output', 'w');
            fwrite($output, "\u{FEFF}");
            fputcsv($output, BatchFileReader::HEADERS);
            fputcsv($output, ['7324011505900003', 'Contoh Nama Karyawan', 'Operator Dump Truck', 'Surface', 'NRP-001', '081234567890']);
            fclose($output);
        }, 'template-rombongan-mcu.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Data pasien untuk kunjungan: dari master pasien backend bila NIK sudah terdaftar,
     * selain itu dari file rombongan.
     *
     * @return array<string, mixed>
     */
    private function snapshotFor(McuBatch $batch, McuBatchParticipant $participant): array
    {
        $matches = rescue(fn () => $this->api->get('cms/patients', ['search' => $participant->nik, 'limit' => 5])->array(), [], false);
        $patient = collect($matches)->firstWhere('nik', $participant->nik);

        $fromFile = [
            'patient_name' => $participant->full_name,
            'nik' => $participant->nik,
            'gender' => $participant->gender,
            'birth_date' => $participant->birth_date?->toDateString(),
            'phone' => $participant->phone,
            'company_id' => $batch->company_id,
            'company_name' => $batch->company_name,
            'job_position' => $participant->job_position,
        ];

        return $patient
            ? [...$fromFile, ...array_filter(PatientSnapshot::fromApi($patient)), 'company_id' => $batch->company_id, 'company_name' => $batch->company_name]
            : $fromFile;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(McuBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'code' => $batch->code,
            'companyId' => $batch->company_id,
            'companyName' => $batch->company_name,
            'scheduledDate' => $batch->scheduled_date->toDateString(),
            'mcuType' => $batch->mcu_type->label(),
            'pic' => $batch->pic,
            'total' => $batch->participants_count ?? null,
            'arrived' => $batch->arrived_count ?? null,
        ];
    }
}
