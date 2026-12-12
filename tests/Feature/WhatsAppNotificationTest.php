<?php

namespace Tests\Feature;

use App\Enums\McuStation;
use App\Enums\StationStatus;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Models\WhatsappMessage;
use App\Services\Clinic\WhatsAppNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const GATEWAY = 'https://api.fonnte.com/send';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.token' => 'token-uji', 'services.whatsapp.url' => self::GATEWAY]);
    }

    public function test_calling_a_patient_to_a_unit_sends_a_whatsapp_message(): void
    {
        Http::fake([self::GATEWAY => Http::response(['status' => true])]);
        $station = $this->visitWithStation(McuStation::Spirometry)->stations->first();

        $this->asUnitStaff('SPR')->post("/cms/unit/nakes/{$station->id}/panggil")->assertRedirect();

        Http::assertSent(fn (Request $request) => $request->url() === self::GATEWAY
            && $request->hasHeader('Authorization', 'token-uji')
            && $request['target'] === '6281234567890'
            && str_contains($request['message'], 'M-001')
            && str_contains($request['message'], 'Spirometri'));
        $this->assertDatabaseHas('whatsapp_messages', [
            'visit_station_id' => $station->id,
            'type' => WhatsappMessage::TYPE_CALL,
            'status' => WhatsappMessage::STATUS_SENT,
        ]);
    }

    public function test_referral_plan_tells_the_patient_without_medical_details(): void
    {
        Http::fake([self::GATEWAY => Http::response(['status' => true])]);
        $station = $this->visitWithStation(McuStation::Spirometry)->stations->first();

        $this->asUnitStaff('SPR')
            ->post("/cms/unit/nakes/{$station->id}/tidak-dilakukan", ['reason' => 'Sesak napas berat', 'plan' => 'RUJUKAN'])
            ->assertRedirect();

        $message = WhatsappMessage::query()->where('type', WhatsappMessage::TYPE_REFERRAL)->sole();
        $this->assertSame(WhatsappMessage::STATUS_SENT, $message->status);
        $this->assertStringContainsString('dirujuk', $message->message);
        $this->assertStringNotContainsString('Sesak napas', $message->message);
    }

    public function test_gateway_failure_or_missing_token_never_blocks_the_call(): void
    {
        Http::fake([self::GATEWAY => Http::response(['status' => false, 'reason' => 'invalid token'])]);
        $station = $this->visitWithStation(McuStation::Spirometry)->stations->first();

        $this->asUnitStaff('SPR')->post("/cms/unit/nakes/{$station->id}/panggil")->assertRedirect();

        $this->assertSame(StationStatus::Called, $station->refresh()->status);
        $this->assertDatabaseHas('whatsapp_messages', ['status' => WhatsappMessage::STATUS_FAILED, 'error' => 'invalid token']);

        config(['services.whatsapp.token' => '']);
        app(WhatsAppNotifier::class)->vitalsCalled($station->visit);

        Http::assertSentCount(1);
        $this->assertDatabaseHas('whatsapp_messages', ['status' => WhatsappMessage::STATUS_SKIPPED, 'error' => 'Gateway WhatsApp belum diisi (WHATSAPP_TOKEN).']);
    }

    public function test_result_ready_and_fit_referral_are_sent_once(): void
    {
        Http::fake([self::GATEWAY => Http::response(['status' => true])]);
        $visit = $this->visitWithStation(McuStation::Spirometry);
        $notifier = app(WhatsAppNotifier::class);

        $notifier->resultReady($visit);
        $notifier->resultReady($visit);
        $notifier->fitReferral($visit, 'Poli Penyakit Dalam', '2026-12-19');
        $notifier->fitReferral($visit, 'Poli Penyakit Dalam', '2026-12-19');

        Http::assertSentCount(2);
        $this->assertStringContainsString('Poli Penyakit Dalam', WhatsappMessage::query()->where('type', WhatsappMessage::TYPE_FIT_REFERRAL)->sole()->message);
    }

    public function test_patient_without_phone_is_skipped(): void
    {
        Http::fake();
        $visit = $this->visitWithStation(McuStation::Spirometry, ['phone' => null]);

        app(WhatsAppNotifier::class)->resultReady($visit);

        Http::assertNothingSent();
        $this->assertDatabaseHas('whatsapp_messages', ['status' => WhatsappMessage::STATUS_SKIPPED, 'phone' => null]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function visitWithStation(McuStation $station, array $attributes = []): PatientVisit
    {
        $visit = PatientVisit::factory()->create([
            'patient_name' => 'Andi Pratama',
            'phone' => '0812-3456-7890',
            'status' => VisitStatus::InProgress,
            'queue_sequence' => 1,
            'queue_number' => 'M-001',
            'mcu_package_id' => 1,
            ...$attributes,
        ]);
        $visit->stations()->create(['station' => $station, 'sequence' => 1, 'status' => StationStatus::Waiting]);

        return $visit->load('stations');
    }

    private function asUnitStaff(string $unitCode): self
    {
        return $this->withSession(['meidac.cms' => ['token' => 'cms-token', 'user' => [
            'id' => 3, 'name' => 'Nakes Unit', 'email' => 'nurse@meidac.test', 'role' => 'NURSE', 'unitCode' => $unitCode,
        ]]]);
    }
}
