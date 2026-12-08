<?php

namespace Tests\Feature;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Models\StationAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Dasbor unit penunjang: satu akun backend per unit (NURSE / DOCTOR + unitCode).
 */
class UnitDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://meidac-api.test/api/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.meidac.url' => 'https://meidac-api.test']);

        Http::fake([
            self::API.'/mcu-packages/1' => Http::response(['success' => true, 'message' => 'OK', 'data' => [
                'id' => 1,
                'examinations' => [
                    ['id' => 11, 'name' => 'Leukosit', 'unit' => '10^3/uL', 'referenceRange' => '4.0 - 10.0', 'category' => ['name' => 'Hematologi Rutin', 'unit' => ['name' => 'LABORATORIUM']]],
                    ['id' => 12, 'name' => 'Amphetamine', 'unit' => null, 'referenceRange' => null, 'category' => ['name' => 'Urinalysis NAPZA', 'unit' => ['name' => 'LABORATORIUM']]],
                    ['id' => 13, 'name' => 'Thorax PA', 'category' => ['name' => 'Thoraks', 'unit' => ['name' => 'RADIOLOGI']]],
                ],
            ]]),
            self::API.'/*' => Http::response(['success' => true, 'message' => 'OK', 'data' => []]),
        ]);
    }

    public function test_unit_accounts_land_on_their_own_dashboard(): void
    {
        $this->asUnitStaff('NURSE', 'SPR')->get('/cms')->assertRedirect('/cms/unit/nakes');
        $this->asUnitStaff('DOCTOR', 'EKG')->get('/cms')->assertRedirect('/cms/unit/baca');
        // Dokter Poli MCU / Poli Umum tetap ke Poli MCU.
        $this->asUnitStaff('DOCTOR', 'POLI_MCU')->get('/cms')->assertRedirect('/cms/poli-mcu');
        $this->asUnitStaff('DOCTOR', null)->get('/cms')->assertRedirect('/cms/poli-mcu');

        $this->asUnitStaff('NURSE', 'SPR')->get('/cms/poli-mcu')->assertForbidden();
        $this->asUnitStaff('DOCTOR', 'EKG')->get('/cms/unit/nakes')->assertForbidden();
    }

    public function test_nurse_only_sees_and_handles_her_own_unit(): void
    {
        $visit = $this->visitWithStations([McuStation::Spirometry, McuStation::Radiology]);
        $radiology = $visit->stations->firstWhere('station', McuStation::Radiology);

        $this->asUnitStaff('NURSE', 'SPR')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/units/nurse')
                ->where('isPlaced', true)
                ->has('units', 1)
                ->where('units.0.code', 'SPR')
                ->has('items', 1)
                ->where('items.0.code', 'SPR')
                ->where('items.0.visit.patientName', 'Andi Pratama'));

        $this->asUnitStaff('NURSE', 'SPR')->get("/cms/unit/nakes/{$radiology->id}")->assertForbidden();
        $this->asUnitStaff('NURSE', 'SPR')->post("/cms/unit/nakes/{$radiology->id}/mulai")->assertForbidden();
    }

    public function test_patient_busy_at_one_unit_cannot_be_called_by_another_and_next_skips_them(): void
    {
        $busyVisit = $this->visitWithStations([McuStation::Eye, McuStation::Radiology]);
        $busyVisit->stations->firstWhere('station', McuStation::Radiology)->update(['status' => StationStatus::InProgress]);
        $busyEye = $busyVisit->stations->firstWhere('station', McuStation::Eye);

        $this->asUnitStaff('NURSE', 'MTA')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page->where('items.0.busyAt', McuStation::Radiology->label()));

        $this->asUnitStaff('NURSE', 'MTA')->post("/cms/unit/nakes/{$busyEye->id}/mulai")->assertRedirect();
        $this->assertSame(StationStatus::Waiting, $busyEye->refresh()->status);

        // Simpan & panggil berikutnya: pasien yang sedang di unit lain dilewati.
        $current = $this->visitWithStations([McuStation::Eye], ['queue_sequence' => 2, 'queue_number' => 'M-002']);
        $free = $this->visitWithStations([McuStation::Eye], ['queue_sequence' => 3, 'queue_number' => 'M-003', 'patient_name' => 'Budi Santoso']);
        $currentStation = $current->stations->first();
        $this->asUnitStaff('NURSE', 'MTA')->post("/cms/unit/nakes/{$currentStation->id}/mulai");

        $freeStation = $free->stations->first();
        $this->asUnitStaff('NURSE', 'MTA')
            ->put("/cms/unit/nakes/{$currentStation->id}", ['measurements' => ['far_right' => '6/6', 'far_left' => '6/6', 'near' => 'N5', 'color_vision' => 'Normal', 'visual_field' => 'Normal', 'glasses' => 'Kacamata koreksi'], 'next' => true])
            ->assertRedirect("/cms/unit/nakes/{$freeStation->id}");

        $this->assertSame(StationStatus::InProgress, $freeStation->refresh()->status);
        $this->assertSame(StationStatus::Waiting, $busyEye->refresh()->status);
    }

    public function test_station_monitoring_is_visible_to_every_role(): void
    {
        foreach ([['NURSE', 'SPR'], ['DOCTOR', 'EKG'], ['FINANCE', null], ['REGISTRATION', null]] as [$role, $unitCode]) {
            $this->asUnitStaff($role, $unitCode)->get('/cms/poli-mcu/monitoring')->assertOk();
        }
    }

    public function test_unit_dashboards_show_patient_board_for_their_unit_only(): void
    {
        $spirometry = $this->visitWithStations([McuStation::Spirometry, McuStation::Ecg])->stations->firstWhere('station', McuStation::Spirometry);
        $this->visitWithStations([McuStation::Radiology], ['patient_name' => 'Budi Radiologi', 'queue_sequence' => 2, 'queue_number' => 'M-002']);

        $this->asUnitStaff('NURSE', 'SPR')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page
                ->has('board.queue', 1)
                ->where('board.queue.0.patientName', 'Andi Pratama')
                ->has('board.queue.0.unitStations', 1)
                ->where('board.queue.0.unitStations.0.id', $spirometry->id)
                ->where('board.queue.0.unitStations.0.status', 'WAITING')
                ->has('board.controls'));

        $this->asUnitStaff('DOCTOR', 'RAD')
            ->get('/cms/unit/baca')
            ->assertInertia(fn (Assert $page) => $page
                ->has('board.queue', 1)
                ->where('board.queue.0.patientName', 'Budi Radiologi')
                ->where('board.queue.0.unitStations.0.code', 'RAD'));
    }

    public function test_nurse_uploads_ecg_and_doctor_reads_it(): void
    {
        $ecg = $this->visitWithStations([McuStation::Ecg])->stations->first();

        $this->asUnitStaff('NURSE', 'EKG')->post("/cms/unit/nakes/{$ecg->id}/mulai")->assertRedirect("/cms/unit/nakes/{$ecg->id}");
        $this->assertSame(StationStatus::InProgress, $ecg->fresh()->status);

        // Unit yang dibaca dokter wajib punya file hasil.
        $this->asUnitStaff('NURSE', 'EKG')->put("/cms/unit/nakes/{$ecg->id}", ['measurements' => []])->assertSessionHasErrors('attachments');

        $this->asUnitStaff('NURSE', 'EKG')
            ->post("/cms/unit/nakes/{$ecg->id}/file", ['file' => UploadedFile::fake()->createWithContent('ekg.pdf', '%PDF-1.4 hasil ekg')])
            ->assertSessionHasNoErrors();

        $attachment = StationAttachment::sole();
        $this->assertSame('application/pdf', $attachment->mime_type);

        $this->asUnitStaff('NURSE', 'EKG')->put("/cms/unit/nakes/{$ecg->id}", ['measurements' => [], 'nurse_notes' => 'Pasien tenang'])->assertRedirect('/cms/unit/nakes?unit=EKG');
        $ecg->refresh();
        $this->assertSame(StationStatus::AwaitingReading, $ecg->status);
        $this->assertFalse($ecg->visit->fresh('stations')->allStationsDone());

        // File bisa dibuka dokter EKG, tidak oleh dokter unit lain.
        $this->asUnitStaff('DOCTOR', 'EKG')->get("/cms/unit/file/{$attachment->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->asUnitStaff('DOCTOR', 'RAD')->get("/cms/unit/file/{$attachment->id}")->assertForbidden();

        $this->asUnitStaff('DOCTOR', 'EKG')
            ->get('/cms/unit/baca')
            ->assertInertia(fn (Assert $page) => $page->component('cms/units/reading')->has('awaiting', 1)->where('awaiting.0.attachmentsCount', 1));

        $this->asUnitStaff('DOCTOR', 'RAD')->put("/cms/unit/baca/{$ecg->id}", ['reading' => 'NORMAL', 'flag' => 'NORMAL'])->assertForbidden();

        $this->asUnitStaff('DOCTOR', 'EKG')
            ->put("/cms/unit/baca/{$ecg->id}", ['reading' => 'SINUS_TACHY', 'flag' => 'ATTENTION', 'reading_notes' => 'HR 110'])
            ->assertRedirect('/cms/unit/baca');

        $ecg->refresh();
        $this->assertSame(StationStatus::Done, $ecg->status);
        $this->assertSame(ResultFlag::Attention, $ecg->flag);
        $this->assertSame('Sinus takikardia. HR 110', $ecg->result);
        $this->assertSame('dr. Unit', $ecg->read_by);

        // Setelah dibaca, nakes tidak bisa mengubah atau menghapus file.
        $this->asUnitStaff('NURSE', 'EKG')->delete("/cms/unit/file/{$attachment->id}")->assertForbidden();
    }

    public function test_spirometry_result_includes_ratio(): void
    {
        $spirometry = $this->visitWithStations([McuStation::Spirometry])->stations->first();
        $spirometry->attachments()->create(['file_name' => 'spiro.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'content' => base64_encode('x')]);

        $this->asUnitStaff('NURSE', 'SPR')->put("/cms/unit/nakes/{$spirometry->id}", ['measurements' => ['fvc' => '4', 'fev1' => '3.2', 'unknown' => 'x']]);
        $this->assertSame(['fvc' => '4', 'fev1' => '3.2'], $spirometry->fresh()->measurements);

        $this->asUnitStaff('DOCTOR', 'SPR')->put("/cms/unit/baca/{$spirometry->id}", ['reading' => 'NORMAL', 'flag' => 'NORMAL']);

        $this->assertSame('Normal (FVC 4 L · FEV1 3,2 L · FEV1/FVC 80%)', $spirometry->fresh()->result);
    }

    public function test_visus_is_finished_by_the_nurse_with_an_automatic_flag(): void
    {
        $eye = $this->visitWithStations([McuStation::Eye])->stations->first();

        $this->asUnitStaff('NURSE', 'MTA')->put("/cms/unit/nakes/{$eye->id}", ['measurements' => ['far_right' => '6/6']])
            ->assertSessionHasErrors(['measurements.far_left', 'measurements.near', 'measurements.color_vision']);

        $this->asUnitStaff('NURSE', 'MTA')->put("/cms/unit/nakes/{$eye->id}", ['measurements' => [
            'far_right' => '6/18',
            'far_left' => '6/6',
            'far_right_corrected' => '6/9',
            'near' => 'N5',
            'color_vision' => 'Buta warna parsial',
            'visual_field' => 'Normal',
            'glasses' => 'Kacamata koreksi',
        ]])->assertSessionHasNoErrors();

        $eye->refresh();
        $this->assertSame(StationStatus::Done, $eye->status);
        $this->assertSame(ResultFlag::Attention, $eye->flag);
        $this->assertStringContainsString('Visus OD 6/9, OS 6/6', $eye->result);

        // Visus tidak punya dokter pembaca.
        $this->asUnitStaff('DOCTOR', 'MTA')->get('/cms/unit/baca')->assertForbidden();
    }

    public function test_lab_form_uses_package_items_and_is_validated_by_the_pathologist(): void
    {
        $lab = $this->visitWithStations([McuStation::Laboratory])->stations->first();

        $this->asUnitStaff('NURSE', 'LAB')
            ->get("/cms/unit/nakes/{$lab->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('cms/units/nurse-form')
                ->where('schema.requiresAttachment', false)
                ->has('measurements.items', 2)
                ->where('measurements.items.0.name', 'Leukosit')
                ->where('measurements.items.0.reference', '4.0 - 10.0')
                ->where('qualitativeItems', ['Amphetamine']));

        // Lab tidak wajib lampiran.
        $this->asUnitStaff('NURSE', 'LAB')->put("/cms/unit/nakes/{$lab->id}", ['measurements' => ['items' => [
            ['name' => 'Leukosit', 'unit' => '10^3/uL', 'reference' => '4.0 - 10.0', 'value' => '12.5', 'flag' => 'HIGH'],
            ['name' => 'Amphetamine', 'unit' => null, 'reference' => null, 'value' => 'Negatif', 'flag' => 'NORMAL'],
        ]]])->assertSessionHasNoErrors();

        $lab->refresh();
        $this->assertSame(StationStatus::AwaitingReading, $lab->status);
        $this->assertSame(ResultFlag::Attention, $lab->flag);

        $this->asUnitStaff('DOCTOR', 'LAB')->put("/cms/unit/baca/{$lab->id}", ['reading' => 'ABNORMAL', 'flag' => 'ATTENTION']);

        $lab->refresh();
        $this->assertSame(StationStatus::Done, $lab->status);
        $this->assertSame('Hasil valid, ada nilai di luar rujukan (2 item · di luar normal: Leukosit 12.5 (Tinggi))', $lab->result);
    }

    public function test_reading_cannot_change_after_resume_decision(): void
    {
        $ecg = $this->visitWithStations([McuStation::Ecg])->stations->first();
        $ecg->update(['status' => StationStatus::Done, 'reading' => 'NORMAL', 'read_at' => now(), 'flag' => ResultFlag::Normal]);
        $ecg->visit->fitToWork()->create([
            'decision' => 'FIT',
            'valid_until' => today()->addYear(),
            'certificate_number' => 'MCU/TEST/0001',
            'decided_by' => 'dr. MCU',
            'decided_at' => now(),
        ]);

        $this->asUnitStaff('DOCTOR', 'EKG')->put("/cms/unit/baca/{$ecg->id}", ['reading' => 'ARRHYTHMIA', 'flag' => 'ATTENTION'])->assertForbidden();
    }

    public function test_login_fills_missing_unit_code_from_account(): void
    {
        Http::swap(new HttpFactory(app('events')));
        Http::fake([
            self::API.'/auth/cms/login' => Http::response(['success' => true, 'message' => 'Login berhasil.', 'data' => [
                'token' => 'nurse-token',
                'user' => ['id' => 5, 'name' => 'Nakes Radiologi', 'email' => 'nurse.rad@meidac.test', 'role' => 'NURSE'],
            ]]),
            self::API.'/auth/cms/me' => Http::response(['success' => true, 'message' => 'OK', 'data' => [
                'id' => 5, 'name' => 'Nakes Radiologi', 'role' => 'NURSE', 'unitCode' => 'RAD', 'unitName' => 'Radiologi',
            ]]),
        ]);

        $this->post('/cms/login', ['email' => 'nurse.rad@meidac.test', 'password' => 'rahasia123'])->assertRedirect('/cms/unit/nakes');
        $this->assertSame('RAD', session('meidac.cms.user.unitCode'));
    }

    /**
     * @param  array<int, McuStation>  $stations
     * @param  array<string, mixed>  $attributes
     */
    private function visitWithStations(array $stations, array $attributes = []): PatientVisit
    {
        $visit = PatientVisit::factory()->create([
            'patient_name' => 'Andi Pratama',
            'status' => VisitStatus::InProgress,
            'queue_sequence' => 1,
            'queue_number' => 'M-001',
            'mcu_package_id' => 1,
            ...$attributes,
        ]);

        foreach (array_values($stations) as $index => $station) {
            $visit->stations()->create(['station' => $station, 'sequence' => $index + 1, 'status' => StationStatus::Waiting]);
        }

        return $visit->load('stations');
    }

    private function asUnitStaff(string $role, ?string $unitCode): self
    {
        $name = $role === 'DOCTOR' ? 'dr. Unit' : 'Nakes Unit';

        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => [
            'id' => 3, 'name' => $name, 'email' => strtolower($role).'@meidac.test', 'role' => $role, 'unitCode' => $unitCode,
        ]]]);
    }
}
