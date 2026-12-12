<?php

namespace App\Services\Clinic;

use App\Enums\VisitStatus;
use App\Models\ConsentTemplate;
use App\Models\McuBatchParticipant;
use App\Models\PatientVisit;
use App\Models\VisitConsent;
use App\Models\VisitConsentLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur consent kunjungan (keputusan diskusi A1 & A8):
 *
 * - MCU: semua dokumen wajib disetujui di setiap kunjungan.
 * - Pelayanan Umum: dokumen tahunan (Persetujuan Umum) cukup sekali setahun atau sampai versinya berubah.
 * - Pasien yang belum setuju / bertanya → "Perlu penjelasan consent" → ditangani Front Office.
 * - Front Office: tanda tangan ulang di meja FO, kembalikan ke pasien, atau batalkan kunjungan.
 * - Kunjungan yang belum disubmit FO kedaluwarsa pada tengah malam.
 */
class VisitConsents
{
    /**
     * Semua dokumen yang berlaku untuk kunjungan ini.
     *
     * @return Collection<int, ConsentTemplate>
     */
    public function documentsFor(PatientVisit $visit): Collection
    {
        return ConsentTemplate::activeFor($visit->purpose, $visit->company_id);
    }

    /**
     * Dokumen yang masih harus ditandatangani (dokumen tahunan yang masih berlaku tidak diminta lagi).
     *
     * @return Collection<int, ConsentTemplate>
     */
    public function pending(PatientVisit $visit): Collection
    {
        return $this->documentsFor($visit)
            ->reject(fn (ConsentTemplate $template) => $this->previousYearlyConsent($visit, $template) !== null)
            ->values();
    }

    /**
     * Tandatangani dokumen yang diminta. Kunjungan portal lalu menunggu verifikasi Front Office.
     *
     * @param  Collection<int, ConsentTemplate>  $templates
     */
    public function sign(PatientVisit $visit, Collection $templates, string $signature, string $via, ?string $staffName = null): void
    {
        DB::transaction(function () use ($visit, $templates, $signature, $via, $staffName) {
            $locked = PatientVisit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($locked->status->isClosed()) {
                throw ValidationException::withMessages(['visit' => 'Kunjungan ini sudah berakhir atau dibatalkan.']);
            }

            foreach ($templates as $template) {
                $this->store($visit, $template, now(), $via, $staffName);
            }

            $this->carryOverYearly($visit);

            $visit->signature = $signature;
            $visit->consented_at = now();

            if (in_array($locked->status, [VisitStatus::WaitingConsent, VisitStatus::ConsentQuestion], true)) {
                $visit->status = VisitStatus::WaitingRegistration;
                $this->issueQueueNumberForIndividual($visit);
            }

            $visit->save();
            $visit->refreshIntake();
            $this->log($visit, $via === VisitConsent::VIA_FRONT_OFFICE ? VisitConsentLog::SIGNED_AT_FO : VisitConsentLog::SIGNED, null, $staffName);
        });
    }

    /**
     * Semua dokumen sudah berlaku dari persetujuan tahunan: kunjungan langsung lanjut tanpa tanda tangan baru.
     */
    public function completeWithoutSigning(PatientVisit $visit, ?string $staffName = null): void
    {
        DB::transaction(function () use ($visit, $staffName) {
            $this->carryOverYearly($visit);

            $visit->consented_at = now();

            if (in_array($visit->status, [VisitStatus::WaitingConsent, VisitStatus::ConsentQuestion], true)) {
                $visit->status = VisitStatus::WaitingRegistration;
                $this->issueQueueNumberForIndividual($visit);
            }

            $visit->save();
            $visit->refreshIntake();
            $this->log($visit, VisitConsentLog::SIGNED, 'Memakai persetujuan tahunan yang masih berlaku.', $staffName);
        });
    }

    /**
     * Pasien perorangan dari portal langsung mendapat nomor antrean setelah persetujuan lengkap.
     * Peserta MCU rombongan hari ini menunggu sampai tiba (pindai QR kedatangan atau check-in rombongan),
     * karena mereka datang bersamaan dan urutan antreannya mengikuti kedatangan.
     */
    private function issueQueueNumberForIndividual(PatientVisit $visit): void
    {
        if ($visit->source !== PatientVisit::SOURCE_PORTAL || $visit->arrived_at !== null || ! $visit->visit_date->isToday() || $this->isBatchParticipantToday($visit)) {
            return;
        }

        $visit->arrived_at = now();
        $visit->assignQueueNumber();
    }

    private function isBatchParticipantToday(PatientVisit $visit): bool
    {
        if (blank($visit->nik)) {
            return false;
        }

        return McuBatchParticipant::query()
            ->where('nik', $visit->nik)
            ->whereHas('batch', fn ($query) => $query->whereDate('scheduled_date', $visit->visit_date))
            ->exists();
    }

    public function markQuestion(PatientVisit $visit, ?string $note): void
    {
        $this->ensureBeforeFrontOffice($visit);
        $visit->update(['status' => VisitStatus::ConsentQuestion]);
        $this->log($visit, VisitConsentLog::QUESTION, $note);
    }

    public function returnToPatient(PatientVisit $visit, ?string $note, ?string $staffName): void
    {
        $this->ensureBeforeFrontOffice($visit);
        // Pasien menandatangani ulang di HP; persetujuan lama tetap tercatat di riwayat.
        $visit->update(['status' => VisitStatus::WaitingConsent, 'consented_at' => null]);
        $this->log($visit, VisitConsentLog::RETURNED, $note, $staffName);
    }

    public function cancel(PatientVisit $visit, ?string $note, ?string $actor): void
    {
        $this->ensureBeforeFrontOffice($visit);
        $visit->update(['status' => VisitStatus::Cancelled, 'finished_at' => now()]);
        $this->log($visit, VisitConsentLog::CANCELLED, $note, $actor);
    }

    /**
     * Kunjungan portal yang belum disubmit Front Office sampai tengah malam menjadi Kedaluwarsa.
     * Nomor antreannya tidak dipakai ulang.
     */
    public function expireOverdue(): int
    {
        $visits = PatientVisit::query()
            ->whereIn('status', VisitStatus::beforeFrontOffice())
            ->whereDate('visit_date', '<', today())
            ->get();

        foreach ($visits as $visit) {
            $visit->update(['status' => VisitStatus::Expired]);
            $this->log($visit, VisitConsentLog::EXPIRED, 'Belum disubmit Front Office sampai tengah malam.');
        }

        return $visits->count();
    }

    public function log(PatientVisit $visit, string $action, ?string $note = null, ?string $actor = null): void
    {
        $visit->consentLogs()->create(['action' => $action, 'note' => $note, 'actor' => $actor]);
    }

    private function ensureBeforeFrontOffice(PatientVisit $visit): void
    {
        if (! in_array($visit->status, VisitStatus::beforeFrontOffice(), true)) {
            throw ValidationException::withMessages(['visit' => 'Kunjungan ini sudah disubmit Front Office atau sudah berakhir.']);
        }
    }

    /**
     * Dokumen tahunan yang masih berlaku dari kunjungan sebelumnya ikut dicatat pada kunjungan ini.
     */
    private function carryOverYearly(PatientVisit $visit): void
    {
        foreach ($this->documentsFor($visit) as $template) {
            $previous = $this->previousYearlyConsent($visit, $template);

            if ($previous !== null && ! $visit->consents()->where('document', $template->key)->exists()) {
                $this->store($visit, $template, $previous->decided_at, $previous->signed_via, $previous->decided_by);
            }
        }
    }

    private function previousYearlyConsent(PatientVisit $visit, ConsentTemplate $template): ?VisitConsent
    {
        if ($template->frequency !== ConsentTemplate::YEARLY || $visit->patient_id === null) {
            return null;
        }

        return VisitConsent::query()
            ->where('consent_template_id', $template->id)
            ->where('decision', VisitConsent::AGREE)
            ->where('decided_at', '>=', now()->subDays(ConsentTemplate::YEARLY_DAYS))
            ->whereHas('visit', fn ($query) => $query->where('patient_id', $visit->patient_id)->whereKeyNot($visit->id))
            ->latest('decided_at')
            ->first();
    }

    private function store(PatientVisit $visit, ConsentTemplate $template, mixed $decidedAt, string $via, ?string $staffName): void
    {
        $visit->consents()->updateOrCreate(['document' => $template->key], [
            'consent_template_id' => $template->id,
            'template_version' => $template->version,
            'decision' => VisitConsent::AGREE,
            'decided_at' => $decidedAt,
            'signed_via' => $via,
            'decided_by' => $staffName,
            'forwarded_to_resume' => $this->isRelevant($visit, $template->key),
        ]);
    }

    /**
     * FO-2: consent khusus pemeriksaan (HIV, narkoba) hanya diteruskan ke resume bila pemeriksaannya ada
     * di isi pemeriksaan kunjungan. Consent umum selalu diteruskan. Isi pemeriksaan belum diketahui = diteruskan.
     */
    public function isRelevant(PatientVisit $visit, string $documentKey): bool
    {
        $pattern = self::EXAMINATION_PATTERNS[$this->documentGroup($documentKey)] ?? null;

        if ($pattern === null || ! is_array($visit->examinations)) {
            return true;
        }

        return collect($visit->examinations)->contains(
            fn ($item) => is_array($item) && preg_match($pattern, ($item['name'] ?? '').' '.($item['category']['name'] ?? '')),
        );
    }

    /**
     * Setelah FO memilih paket: centang "diteruskan ke resume" disetel ulang sesuai isi pemeriksaan (FO masih bisa mengubah).
     */
    public function applyForwardingDefaults(PatientVisit $visit): void
    {
        foreach ($visit->consents()->get() as $consent) {
            $consent->update(['forwarded_to_resume' => $this->isRelevant($visit, $consent->document)]);
        }
    }

    /** Dokumen consent yang terkait pemeriksaan tertentu. */
    private const EXAMINATION_PATTERNS = [
        'hiv' => '/hiv/i',
        'narkoba' => '/narkoba|napza|amfetamin|amphetamin|morfin|morphin|thc|benzodiazepin|kokain|cocaine|drug/i',
    ];

    private function documentGroup(string $documentKey): ?string
    {
        foreach (array_keys(self::EXAMINATION_PATTERNS) as $group) {
            if (str_contains(strtolower($documentKey), $group)) {
                return $group;
            }
        }

        return null;
    }
}
