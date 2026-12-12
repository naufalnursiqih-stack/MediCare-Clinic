<?php

namespace App\Services\Clinic;

use App\Models\PatientLoginIdentity;
use App\Models\PatientVisit;
use App\Models\VisitStation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pesan WhatsApp otomatis ke pasien lewat gateway (Fonnte).
 *
 * Setiap pesan dicatat di `whatsapp_messages`. Pengiriman tidak pernah menggagalkan alur klinik:
 * bila gateway belum diisi tokennya, pasien tanpa No. HP, atau gateway gagal, pesan hanya dicatat.
 * Isi pesan sengaja tidak memuat hasil pemeriksaan (data medis).
 */
class WhatsAppNotifier
{
    /**
     * Pasien dipanggil ke unit (antrean dinamis).
     */
    public function stationCalled(VisitStation $station): void
    {
        $visit = $station->visit;

        $this->send($visit, WhatsappMessage::TYPE_CALL, $this->greeting($visit)
            ."nomor antrean *{$visit->queue_number}* dipanggil ke *{$station->station->label()}*. Silakan menuju ruangan sekarang.", $station->id);
    }

    /**
     * Pasien dipanggil ke meja tanda vital Front Office.
     */
    public function vitalsCalled(PatientVisit $visit): void
    {
        $this->send($visit, WhatsappMessage::TYPE_CALL, $this->greeting($visit)
            ."nomor antrean *{$visit->queue_number}* dipanggil ke *meja Tanda Vital (Front Office)*. Silakan menuju meja sekarang.");
    }

    /**
     * Pemeriksaan tidak bisa dilakukan hari ini: susulan atau rujukan ke luar.
     */
    public function followUpPlanned(VisitStation $station, string $plan): void
    {
        $visit = $station->visit;
        $examination = $station->station->label();

        if ($plan === DynamicQueue::PLAN_FOLLOW_UP) {
            $this->send($visit, WhatsappMessage::TYPE_FOLLOW_UP, $this->greeting($visit)
                ."pemeriksaan *{$examination}* Anda belum dapat dilakukan hari ini. Mohon datang kembali untuk pemeriksaan susulan; petugas klinik akan menginformasikan jadwalnya.", $station->id);
        } elseif ($plan === DynamicQueue::PLAN_REFERRAL) {
            $this->send($visit, WhatsappMessage::TYPE_REFERRAL, $this->greeting($visit)
                ."pemeriksaan *{$examination}* Anda dirujuk ke fasilitas kesehatan lain. Setelah selesai, mohon serahkan hasil pemeriksaan rujukan ke Front Office klinik.", $station->id);
        }
    }

    /**
     * Hasil MCU selesai (sertifikat pertama terbit). Tidak dikirim ulang saat sertifikat direvisi.
     */
    public function resultReady(PatientVisit $visit): void
    {
        $handover = $visit->company_name && $visit->isBilledToCompany()
            ? "Hasil diserahkan melalui {$visit->company_name}."
            : 'Hasil dapat diambil di Front Office klinik.';

        $this->sendOnce($visit, WhatsappMessage::TYPE_RESULT_READY, $this->greeting($visit)
            ."hasil Medical Check Up Anda tanggal {$visit->visit_date->translatedFormat('d F Y')} sudah selesai. {$handover}");
    }

    /**
     * Keputusan Poli MCU merujuk pasien ke poli untuk tindak lanjut.
     */
    public function fitReferral(PatientVisit $visit, string $poli, ?string $controlDate): void
    {
        $date = $controlDate ? ' pada '.now()->parse($controlDate)->translatedFormat('l, d F Y').' pukul 08.00–12.00' : '';

        $this->sendOnce($visit, WhatsappMessage::TYPE_FIT_REFERRAL, $this->greeting($visit)
            ."berdasarkan hasil Medical Check Up, Anda dijadwalkan kontrol ke *{$poli}*{$date}. Mohon membawa kartu identitas saat datang.");
    }

    /**
     * Kirim satu kali per kunjungan & jenis pesan (pesan yang sudah terkirim tidak diulang).
     */
    private function sendOnce(PatientVisit $visit, string $type, string $message): void
    {
        $alreadySent = WhatsappMessage::query()
            ->where('patient_visit_id', $visit->id)
            ->where('type', $type)
            ->where('status', WhatsappMessage::STATUS_SENT)
            ->exists();

        if (! $alreadySent) {
            $this->send($visit, $type, $message);
        }
    }

    private function send(PatientVisit $visit, string $type, string $message, ?int $stationId = null): WhatsappMessage
    {
        $phone = self::internationalPhone($visit->phone);
        $message .= "\n\n_".config('services.whatsapp.clinic_name').'_';
        $token = (string) config('services.whatsapp.token');

        [$status, $error] = match (true) {
            $phone === null => [WhatsappMessage::STATUS_SKIPPED, 'Pasien tidak punya No. HP.'],
            $token === '' => [WhatsappMessage::STATUS_SKIPPED, 'Gateway WhatsApp belum diisi (WHATSAPP_TOKEN).'],
            default => $this->deliver($token, $phone, $message),
        };

        return WhatsappMessage::query()->create([
            'patient_visit_id' => $visit->id,
            'visit_station_id' => $stationId,
            'phone' => $phone,
            'type' => $type,
            'message' => $message,
            'status' => $status,
            'error' => $error === null ? null : mb_substr($error, 0, 500),
        ]);
    }

    /**
     * POST ke gateway Fonnte. Gagal (timeout, token salah, nomor tidak terdaftar WA) dicatat, tidak dilempar.
     *
     * @return array{0: string, 1: string|null}
     */
    private function deliver(string $token, string $phone, string $message): array
    {
        try {
            $response = Http::asForm()
                ->withHeaders(['Authorization' => $token])
                ->timeout((int) config('services.whatsapp.timeout', 5))
                ->post((string) config('services.whatsapp.url'), ['target' => $phone, 'message' => $message, 'countryCode' => '62']);

            if ($response->successful() && $response->json('status') !== false) {
                return [WhatsappMessage::STATUS_SENT, null];
            }

            return [WhatsappMessage::STATUS_FAILED, (string) ($response->json('reason') ?? $response->json('detail') ?? 'HTTP '.$response->status())];
        } catch (Throwable $exception) {
            return [WhatsappMessage::STATUS_FAILED, $exception->getMessage()];
        }
    }

    private function greeting(PatientVisit $visit): string
    {
        return 'Yth. Bpk/Ibu '.($visit->patient_name ?: 'Pasien').",\n";
    }

    /**
     * No. HP ke format internasional tanpa "+": 0812... → 62812...
     */
    public static function internationalPhone(?string $phone): ?string
    {
        $local = PatientLoginIdentity::normalizePhone($phone);

        return $local === null ? null : '62'.substr($local, 1);
    }
}
