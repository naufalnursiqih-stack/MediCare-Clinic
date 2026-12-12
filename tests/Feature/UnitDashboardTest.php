<?php

namespace Tests\Feature;

use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Models\StationAttachment;
use App\Services\Mcu\UnitResultForms;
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
            ->assertInertia(fn (Assert $page) => $page->where('items.0.busyAt', 'Sedang di '.McuStation::Radiology->shortLabel()));

        $this->asUnitStaff('NURSE', 'MTA')->post("/cms/unit/nakes/{$busyEye->id}/mulai")->assertRedirect();
        $this->assertSame(StationStatus::Waiting, $busyEye->refresh()->status);

        // Simpan & panggil berikutnya: pasien yang sedang di unit lain dilewati.
        $current = $this->visitWithStations([McuStation::Eye], ['queue_sequence' => 2, 'queue_number' => 'M-002']);
        $free = $this->visitWithStations([McuStation::Eye], ['queue_sequence' => 3, 'queue_number' => 'M-003', 'patient_name' => 'Budi Santoso']);
        $currentStation = $current->stations->first();
        $this->asUnitStaff('NURSE', 'MTA')->post("/cms/unit/nakes/{$currentStation->id}/mulai");

        $freeStation = $free->stations->first();
        $this->asUnitStaff('NURSE', 'MTA')
            ->put("/cms/unit/nakes/{$currentStation->id}", ['measurements' => ['far_right' => '6/6', 'far_left' => '6/6', 'glasses' => 'Tidak'], 'next' => true])
            ->assertRedirect("/cms/unit/nakes/{$freeStation->id}");

        // Pasien berikutnya dipanggil (dicadangkan), pemeriksaan dimulai saat ia tiba.
        $this->assertSame(StationStatus::Called, $freeStation->refresh()->status);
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

    public function test_audiometry_nurse_uploads_result_and_doctor_fills_both_ears(): void
    {
        $audio = $this->visitWithStations([McuStation::Audiometry])->stations->first();

        $this->asUnitStaff('NURSE', 'AUD')->post("/cms/unit/nakes/{$audio->id}/mulai");
        $this->asUnitStaff('NURSE', 'AUD')->post("/cms/unit/nakes/{$audio->id}/file", ['file' => UploadedFile::fake()->createWithContent('audiogram.pdf', '%PDF-1.4 audiogram')]);
        // Nakes cukup mengunggah hasil alat, tanpa isian ambang per frekuensi.
        $this->asUnitStaff('NURSE', 'AUD')->put("/cms/unit/nakes/{$audio->id}", ['measurements' => []])->assertRedirect('/cms/unit/nakes?unit=AUD');
        $this->assertSame(StationStatus::AwaitingReading, $audio->fresh()->status);

        $this->asUnitStaff('DOCTOR', 'AUD')
            ->get("/cms/unit/baca/{$audio->id}")
            ->assertInertia(fn (Assert $page) => $page->where('schema.readingFields.0.label', 'Auris Dextra')->where('schema.conclusions', []));

        $this->asUnitStaff('DOCTOR', 'AUD')
            ->put("/cms/unit/baca/{$audio->id}", ['flag' => 'NORMAL', 'reading_fields' => ['auris_dextra' => 'Normal']])
            ->assertSessionHasErrors('reading_fields.auris_sinistra');

        $this->asUnitStaff('DOCTOR', 'AUD')
            ->put("/cms/unit/baca/{$audio->id}", ['flag' => 'ATTENTION', 'reading_fields' => ['auris_dextra' => 'Normal', 'auris_sinistra' => 'Tuli sensorineural ringan']])
            ->assertRedirect('/cms/unit/baca');

        $audio->refresh();
        $this->assertSame(StationStatus::Done, $audio->status);
        $this->assertSame('Auris Dextra: Normal; Auris Sinistra: Tuli sensorineural ringan', $audio->result);
        $this->assertSame(['auris_dextra' => 'Normal', 'auris_sinistra' => 'Tuli sensorineural ringan'], $audio->reading_fields);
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

        // L3: hanya visus jauh + kacamata; visus dekat & lapang pandang tidak ada lagi.
        $this->asUnitStaff('NURSE', 'MTA')->put("/cms/unit/nakes/{$eye->id}", ['measurements' => ['far_right' => '6/6']])
            ->assertSessionHasErrors(['measurements.far_left', 'measurements.glasses'])
            ->assertSessionDoesntHaveErrors(['measurements.near', 'measurements.visual_field', 'measurements.color_vision']);

        // Tanpa kacamata: nilai "dengan kacamata" diabaikan.
        $this->asUnitStaff('NURSE', 'MTA')->put("/cms/unit/nakes/{$eye->id}", ['measurements' => [
            'glasses' => 'Tidak',
            'far_right' => '6/18',
            'far_left' => '6/6',
            'far_right_corrected' => '6/6',
        ]])->assertSessionHasNoErrors();

        $eye->refresh();
        $this->assertSame(StationStatus::Done, $eye->status);
        $this->assertSame(ResultFlag::Attention, $eye->flag);
        $this->assertArrayNotHasKey('far_right_corrected', $eye->measurements);
        $this->assertSame('Visus jauh OD 6/18, OS 6/6; tanpa kacamata', $eye->result);

        // Berkacamata: hasil dengan kacamata dipakai bila lebih baik, dan formatnya sama dengan form dokter.
        $eye->update(['status' => StationStatus::InProgress]);
        $this->asUnitStaff('NURSE', 'MTA')->put("/cms/unit/nakes/{$eye->id}", ['measurements' => [
            'glasses' => 'Ya',
            'far_right' => '6/18',
            'far_left' => '6/6',
            'far_right_corrected' => '6/9',
        ]])->assertSessionHasNoErrors();

        $eye->refresh();
        $this->assertSame(ResultFlag::Normal, $eye->flag);
        $this->assertSame('Visus jauh OD 6/9, OS 6/6; berkacamata', $eye->result);
        $this->assertSame(
            ['mata.visus_jauh' => ['value' => 'Normal', 'side' => null, 'note' => null, 'right' => '6/9', 'left' => '6/6', 'glasses' => 'Ya']],
            app(UnitResultForms::class)->visusAnswers($eye->measurements),
        );

        // Visus tidak punya dokter pembaca.
        $this->asUnitStaff('DOCTOR', 'MTA')->get('/cms/unit/baca')->assertForbidden();
    }

    public function test_lab_form_uses_package_items_and_is_finished_by_the_analyst(): void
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

        // Lab tidak wajib lampiran dan cukup diisi analis (satu role, tanpa dokter pembaca).
        $this->asUnitStaff('NURSE', 'LAB')->put("/cms/unit/nakes/{$lab->id}", ['measurements' => ['items' => [
            ['name' => 'Leukosit', 'unit' => '10^3/uL', 'reference' => '4.0 - 10.0', 'value' => '12.5', 'flag' => 'HIGH'],
            ['name' => 'Amphetamine', 'unit' => null, 'reference' => null, 'value' => 'Negatif', 'flag' => 'NORMAL'],
        ]]])->assertSessionHasNoErrors();

        $lab->refresh();
        $this->assertSame(StationStatus::Done, $lab->status);
        $this->assertSame(ResultFlag::Attention, $lab->flag);
        $this->assertStringContainsString('Leukosit 12.5 (Tinggi)', (string) $lab->result);

        $this->asUnitStaff('DOCTOR', 'LAB')->put("/cms/unit/baca/{$lab->id}", ['reading' => 'ABNORMAL', 'flag' => 'ATTENTION'])->assertForbidden();
    }

    public function test_lab_takes_sample_first_then_patient_moves_on_and_results_follow_later(): void
    {
        $first = $this->visitWithStations([McuStation::Laboratory, McuStation::Spirometry]);
        $second = $this->visitWithStations([McuStation::Laboratory], ['queue_sequence' => 2, 'queue_number' => 'M-002', 'patient_name' => 'Budi Santoso']);
        $lab = $first->stations->firstWhere('station', McuStation::Laboratory);
        $spirometry = $first->stations->firstWhere('station', McuStation::Spirometry);
        $nextLab = $second->stations->first();

        $this->asUnitStaff('NURSE', 'LAB')->post('/cms/unit/nakes/panggil-berikutnya', ['unit' => 'LAB']);
        $this->assertSame(StationStatus::Called, $lab->refresh()->status);

        // "Sampel diambil & berikutnya": tidak membuka form hasil, pasien berikutnya langsung dipanggil.
        $this->asUnitStaff('NURSE', 'LAB')
            ->post("/cms/unit/nakes/{$lab->id}/sampel", ['next' => true])
            ->assertRedirect('/cms/unit/nakes?unit=LAB');

        $lab->refresh();
        $this->assertSame(StationStatus::SampleTaken, $lab->status);
        $this->assertNotNull($lab->sample_taken_at);
        $this->assertNotNull($lab->document_number);
        $this->assertSame(StationStatus::Called, $nextLab->refresh()->status);

        // Pasien langsung bisa dipanggil unit lain; resume masih menunggu hasil lab.
        $this->asUnitStaff('NURSE', 'SPR')->post("/cms/unit/nakes/{$spirometry->id}/panggil")->assertSessionHasNoErrors();
        $this->assertSame(StationStatus::Called, $spirometry->refresh()->status);
        $this->assertFalse($first->fresh()->allStationsDone());

        // Daftar lab memisahkan "menunggu input hasil".
        $this->asUnitStaff('NURSE', 'LAB')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page->where('stats.sampleTaken', 1));

        // Analis mengisi hasil belakangan.
        $this->asUnitStaff('NURSE', 'LAB')->put("/cms/unit/nakes/{$lab->id}", ['measurements' => ['items' => [
            ['name' => 'Leukosit', 'unit' => '10^3/uL', 'reference' => '4.0 - 10.0', 'value' => '7.0', 'flag' => 'NORMAL'],
        ]]])->assertSessionHasNoErrors();
        $this->assertSame(StationStatus::Done, $lab->refresh()->status);

        // Tombol "Mulai" di Lab juga berarti ambil sampel, bukan membuka form.
        $this->asUnitStaff('NURSE', 'LAB')->post("/cms/unit/nakes/{$nextLab->id}/mulai")->assertRedirect('/cms/unit/nakes?unit=LAB');
        $this->assertSame(StationStatus::SampleTaken, $nextLab->refresh()->status);
    }

    public function test_reading_after_resume_decision_is_a_revision_with_reason_and_asks_poli_mcu_to_review(): void
    {
        $ecg = $this->visitWithStations([McuStation::Ecg])->stations->first();
        $ecg->update(['status' => StationStatus::Done, 'reading' => 'NORMAL', 'read_at' => now(), 'flag' => ResultFlag::Normal, 'result' => 'Normal']);
        $visit = $ecg->visit;
        $visit->fitToWork()->create([
            'decision' => 'FIT',
            'certificate_number' => 'MCU/TEST/0001',
            'decided_by' => 'dr. MCU',
            'decided_at' => now(),
        ]);

        // Tanpa alasan ditolak; unit lain tidak bisa merevisi.
        $this->asUnitStaff('DOCTOR', 'EKG')->put("/cms/unit/baca/{$ecg->id}", ['reading' => 'ARRHYTHMIA', 'flag' => 'ATTENTION'])->assertSessionHasErrors('revision_reason');
        $this->asUnitStaff('DOCTOR', 'RAD')->put("/cms/unit/baca/{$ecg->id}", ['reading' => 'ARRHYTHMIA', 'flag' => 'ATTENTION', 'revision_reason' => 'Koreksi bacaan'])->assertForbidden();

        $this->asUnitStaff('DOCTOR', 'EKG')
            ->put("/cms/unit/baca/{$ecg->id}", ['reading' => 'ARRHYTHMIA', 'flag' => 'ATTENTION', 'revision_reason' => 'Salah membaca irama'])
            ->assertSessionHasNoErrors();

        $this->assertSame('ARRHYTHMIA', $ecg->refresh()->reading);
        $revision = $visit->stationRevisions()->sole();
        $this->assertSame('DOCTOR', $revision->role);
        $this->assertSame('Normal', $revision->before['result']);
        $this->assertNotNull($visit->refresh()->review_requested_at);
        $this->assertStringContainsString('Salah membaca irama', (string) $visit->review_reason);

        // Poli MCU melihat daftar "Perlu ditinjau ulang", lalu menyatakan kesimpulan tetap.
        $this->asUnitStaff('DOCTOR', null)
            ->get('/cms/poli-mcu/resume')
            ->assertInertia(fn (Assert $page) => $page->has('needsReview', 1)->where('needsReview.0.id', $visit->id));
        $this->asUnitStaff('DOCTOR', null)->post("/cms/poli-mcu/resume/{$visit->id}/tinjau")->assertRedirect('/cms/poli-mcu/resume');
        $this->assertNull($visit->refresh()->review_requested_at);
        $this->assertSame('MCU/TEST/0001', $visit->fitToWork->certificate_number);
    }

    public function test_nurse_revises_own_locked_result_with_reason_and_certificate_can_be_handed_over(): void
    {
        $eye = $this->visitWithStations([McuStation::Eye])->stations->first();
        $eye->update(['status' => StationStatus::Done, 'result' => 'Visus 6/6', 'measurements' => ['far_right' => '6/6']]);
        $visit = $eye->visit;
        $visit->fitToWork()->create(['decision' => 'FIT', 'certificate_number' => 'MCU/TEST/0002', 'decided_at' => now()]);
        $measurements = ['far_right' => '6/9', 'far_left' => '6/6', 'glasses' => 'Tidak'];

        $this->asUnitStaff('NURSE', 'MTA')
            ->get("/cms/unit/nakes/{$eye->id}")
            ->assertInertia(fn (Assert $page) => $page->where('canEdit', false)->where('canRevise', true));

        $this->asUnitStaff('NURSE', 'MTA')->put("/cms/unit/nakes/{$eye->id}", ['measurements' => $measurements])->assertSessionHasErrors('revision_reason');
        $this->asUnitStaff('NURSE', 'MTA')
            ->put("/cms/unit/nakes/{$eye->id}", ['measurements' => $measurements, 'revision_reason' => 'Salah input visus kanan'])
            ->assertSessionHasNoErrors();

        $this->assertSame('6/9', $eye->refresh()->measurements['far_right']);
        $this->assertSame(StationStatus::Done, $eye->status);
        $this->assertSame('Visus 6/6', $visit->stationRevisions()->sole()->before['result']);
        $this->assertNotNull($visit->refresh()->review_requested_at);

        // Penanda "sudah diserahkan ke perusahaan".
        $this->asUnitStaff('DOCTOR', null)->post("/cms/poli-mcu/sertifikat/{$visit->id}/diserahkan")->assertRedirect();
        $this->assertNotNull($visit->fitToWork()->value('handed_over_at'));
        $this->asUnitStaff('DOCTOR', null)
            ->get("/cms/poli-mcu/sertifikat/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page->whereNot('certificate.handedOverAt', null)->where('reviewReason', fn (string $reason) => str_contains($reason, 'Salah input visus kanan')));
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

    public function test_call_reserves_patient_and_no_show_moves_them_to_the_end(): void
    {
        $first = $this->visitWithStations([McuStation::Spirometry]);
        $second = $this->visitWithStations([McuStation::Spirometry], ['queue_sequence' => 2, 'queue_number' => 'M-002', 'patient_name' => 'Budi Santoso']);
        $firstStation = $first->stations->first();
        $secondStation = $second->stations->first();

        $this->asUnitStaff('NURSE', 'SPR')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page->where('recommended.SPR', $firstStation->id));

        $this->asUnitStaff('NURSE', 'SPR')->post('/cms/unit/nakes/panggil-berikutnya', ['unit' => 'SPR'])->assertRedirect();
        $this->assertSame(StationStatus::Called, $firstStation->refresh()->status);
        $this->assertNotNull($firstStation->called_at);

        // Tidak hadir: kembali menunggu di akhir antrean; berikutnya pasien kedua.
        $this->asUnitStaff('NURSE', 'SPR')->post("/cms/unit/nakes/{$firstStation->id}/lewati")->assertRedirect('/cms/unit/nakes?unit=SPR');
        $this->assertSame(StationStatus::Waiting, $firstStation->refresh()->status);
        $this->assertNotNull($firstStation->requeued_at);

        $this->asUnitStaff('NURSE', 'SPR')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page->where('recommended.SPR', $secondStation->id));

        // Panggil lalu mulai saat pasien tiba.
        $this->asUnitStaff('NURSE', 'SPR')->post("/cms/unit/nakes/{$secondStation->id}/panggil")->assertRedirect();
        $this->asUnitStaff('NURSE', 'SPR')->post("/cms/unit/nakes/{$secondStation->id}/mulai")->assertRedirect("/cms/unit/nakes/{$secondStation->id}");
        $this->assertSame(StationStatus::InProgress, $secondStation->refresh()->status);
    }

    public function test_called_patient_is_reserved_for_a_few_minutes_then_released(): void
    {
        $visit = $this->visitWithStations([McuStation::Spirometry, McuStation::Audiometry]);
        $spirometry = $visit->stations->firstWhere('station', McuStation::Spirometry);
        $audiometry = $visit->stations->firstWhere('station', McuStation::Audiometry);

        $this->asUnitStaff('NURSE', 'SPR')->post("/cms/unit/nakes/{$spirometry->id}/panggil");
        $this->assertSame(StationStatus::Called, $spirometry->refresh()->status);

        // Unit lain tidak bisa memanggil pasien yang sedang dicadangkan.
        $this->asUnitStaff('NURSE', 'AUD')->post("/cms/unit/nakes/{$audiometry->id}/panggil")->assertSessionHasErrors('station');
        $this->assertSame(StationStatus::Waiting, $audiometry->refresh()->status);

        $this->travel((int) config('clinic.call_reserve_minutes') + 1)->minutes();

        $this->asUnitStaff('NURSE', 'AUD')->get('/cms/unit/nakes')->assertOk();
        $this->assertSame(StationStatus::Waiting, $spirometry->refresh()->status);
        $this->asUnitStaff('NURSE', 'AUD')->post("/cms/unit/nakes/{$audiometry->id}/panggil")->assertSessionHasNoErrors();
        $this->assertSame(StationStatus::Called, $audiometry->refresh()->status);
    }

    public function test_lab_sample_comes_first_and_treadmill_needs_a_recovery_break(): void
    {
        $visit = $this->visitWithStations([McuStation::Laboratory, McuStation::Spirometry, McuStation::Treadmill]);
        $lab = $visit->stations->firstWhere('station', McuStation::Laboratory);
        $treadmill = $visit->stations->firstWhere('station', McuStation::Treadmill);

        $this->asUnitStaff('NURSE', 'SPR')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.0.busyAt', 'Menunggu pengambilan sampel lab')
                ->where('recommended.SPR', null));

        $lab->update(['status' => StationStatus::Done, 'finished_at' => now()]);
        $treadmill->update(['status' => StationStatus::AwaitingReading, 'submitted_at' => now()]);

        $this->asUnitStaff('NURSE', 'SPR')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page->where('items.0.busyAt', fn (string $reason) => str_starts_with($reason, 'Jeda pemulihan treadmill')));

        $this->travel((int) config('clinic.treadmill_recovery_minutes') + 1)->minutes();

        $this->asUnitStaff('NURSE', 'SPR')
            ->get('/cms/unit/nakes')
            ->assertInertia(fn (Assert $page) => $page->where('items.0.busyAt', null));
    }

    public function test_not_performed_station_keeps_resume_and_certificate_as_draft_until_follow_up_result(): void
    {
        $visit = $this->visitWithStations([McuStation::Spirometry]);
        $station = $visit->stations->first();

        $this->asUnitStaff('NURSE', 'SPR')
            ->post("/cms/unit/nakes/{$station->id}/tidak-dilakukan", ['reason' => 'Alat rusak', 'plan' => 'SUSULAN'])
            ->assertRedirect('/cms/unit/nakes?unit=SPR');

        $station->refresh();
        $this->assertSame(StationStatus::NotPerformed, $station->status);
        $this->assertSame('SUSULAN', $station->follow_up_plan);
        $this->assertTrue($visit->fresh()->allStationsDone());
        $this->assertCount(1, $visit->fresh()->pendingFollowUps());

        $visit->fitToWork()->create(['decision' => 'FIT', 'decided_at' => now(), 'certificate_number' => 'MCU/KMU/2026/12/0001']);

        $this->asUnitStaff('DOCTOR', null)
            ->get("/cms/poli-mcu/sertifikat/{$visit->id}")
            ->assertInertia(fn (Assert $page) => $page->has('pendingFollowUps', 1)->where('pendingFollowUps.0.plan', 'SUSULAN'));

        // Hasil susulan diunggah nakes: penanda draf hilang.
        $this->asUnitStaff('NURSE', 'SPR')
            ->post("/cms/unit/nakes/{$station->id}/file", ['file' => UploadedFile::fake()->createWithContent('spiro.pdf', '%PDF-1.4 susulan')]);
        $this->asUnitStaff('NURSE', 'SPR')->put("/cms/unit/nakes/{$station->id}", ['measurements' => []])->assertSessionHasNoErrors();

        $station->refresh();
        $this->assertSame(StationStatus::AwaitingReading, $station->status);
        $this->assertNull($station->follow_up_plan);
        $this->assertSame([], $visit->fresh()->pendingFollowUps());
    }

    public function test_lab_and_radiology_numbers_are_given_when_examination_starts(): void
    {
        $first = $this->visitWithStations([McuStation::Laboratory, McuStation::Radiology])->stations;
        $second = $this->visitWithStations([McuStation::Laboratory], ['queue_sequence' => 2, 'queue_number' => 'M-002'])->stations;
        $day = now()->format('ymd');

        $this->asUnitStaff('NURSE', 'LAB')->post("/cms/unit/nakes/{$first[0]->id}/mulai");
        $this->asUnitStaff('NURSE', 'LAB')->post("/cms/unit/nakes/{$second[0]->id}/mulai");

        $this->assertSame("LAB-{$day}0001", $first[0]->refresh()->document_number);
        $this->assertSame("LAB-{$day}0002", $second[0]->refresh()->document_number);

        $first[0]->update(['status' => StationStatus::Done]);
        $this->asUnitStaff('NURSE', 'RAD')->post("/cms/unit/nakes/{$first[1]->id}/mulai");
        $this->assertSame("RAD-{$day}0001", $first[1]->refresh()->document_number);
    }

    public function test_queue_tv_display_shows_numbers_only_and_can_require_a_key(): void
    {
        $visit = $this->visitWithStations([McuStation::Spirometry]);
        $visit->stations->first()->update(['status' => StationStatus::Called, 'called_at' => now()]);

        $this->get('/layar-antrean')
            ->assertInertia(fn (Assert $page) => $page
                ->component('queue-display')
                ->where('calls.0.queueNumber', 'M-001')
                ->where('calls.0.unit', McuStation::Spirometry->label())
                ->missing('calls.0.patientName'));

        config(['clinic.display_key' => 'rahasia-tv']);
        $this->get('/layar-antrean')->assertForbidden();
        $this->get('/layar-antrean?kunci=rahasia-tv')->assertOk();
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
