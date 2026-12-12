<?php

namespace App\Services\Clinic;

use App\Models\CertificateHistory;
use App\Models\FitToWorkResult;
use App\Models\PatientVisit;
use App\Models\StationRevision;
use App\Models\VisitStation;

/**
 * Revisi hasil pemeriksaan (keputusan diskusi A4).
 *
 * - Setiap unit hanya merevisi pemeriksaan yang dikerjakannya, dengan alasan; isi lama disimpan.
 * - Revisi setelah sertifikat terbit menandai kunjungan "perlu ditinjau ulang" untuk Poli MCU.
 * - Sertifikat yang diganti disimpan sebagai riwayat berstatus DICABUT; nomor baru bersufiks -R1, -R2, ...
 */
class ResultRevisions
{
    /** Alasan revisi minimal sekian karakter agar tidak asal diisi. */
    public const MIN_REASON = 5;

    public static function reasonRules(): array
    {
        return ['required', 'string', 'min:'.self::MIN_REASON, 'max:500'];
    }

    public static function reasonMessages(): array
    {
        return [
            'revision_reason.required' => 'Isi alasan revisi.',
            'revision_reason.min' => 'Alasan revisi minimal '.self::MIN_REASON.' karakter.',
        ];
    }

    /**
     * Catat revisi stasiun (sebelum isi baru disimpan) dan minta Poli MCU meninjau ulang bila sertifikat sudah terbit.
     */
    public function record(VisitStation $station, string $role, string $reason, ?string $staffName): StationRevision
    {
        $revision = StationRevision::create([
            'visit_station_id' => $station->id,
            'patient_visit_id' => $station->patient_visit_id,
            'role' => $role,
            'reason' => $reason,
            'before' => [
                'status' => $station->status->value,
                'measurements' => $station->measurements,
                'nurse_notes' => $station->nurse_notes,
                'reading' => $station->reading,
                'reading_notes' => $station->reading_notes,
                'reading_fields' => $station->reading_fields,
                'flag' => $station->flag?->value,
                'result' => $station->result,
                'performed_by' => $station->performed_by,
                'read_by' => $station->read_by,
            ],
            'revised_by' => $staffName,
        ]);

        $visit = $station->visit;

        if ($visit->fitToWork()->exists()) {
            $visit->update([
                'review_requested_at' => now(),
                'review_reason' => "{$station->station->label()}: {$reason}",
            ]);
        }

        return $revision;
    }

    /**
     * Terbitkan ulang sertifikat: yang lama disimpan sebagai DICABUT, nomor baru bersufiks -R{n}.
     *
     * @param  array<string, mixed>  $attributes  isi keputusan baru (decision, restrictions, notes, ...)
     */
    public function reissue(PatientVisit $visit, FitToWorkResult $current, array $attributes, string $reason, ?string $staffName): FitToWorkResult
    {
        CertificateHistory::create([
            'patient_visit_id' => $visit->id,
            'certificate_number' => $current->certificate_number,
            'decision' => $current->decision,
            'restrictions' => $current->restrictions,
            'notes' => $current->notes,
            'decided_by' => $current->decided_by,
            'decided_at' => $current->decided_at,
            'handed_over_at' => $current->handed_over_at,
            'revoked_at' => now(),
            'revoked_by' => $staffName,
            'revoke_reason' => $reason,
        ]);

        $revision = $current->revision + 1;

        $current->update([
            ...$attributes,
            'revision' => $revision,
            'certificate_number' => self::baseNumber($current->certificate_number).'-R'.$revision,
            'handed_over_at' => null,
            'handed_over_by' => null,
        ]);

        $this->clearReview($visit);

        return $current;
    }

    /**
     * Poli MCU sudah meninjau revisi hasil: kesimpulan tetap, penanda dilepas.
     */
    public function clearReview(PatientVisit $visit): void
    {
        $visit->update(['review_requested_at' => null, 'review_reason' => null]);
    }

    public static function baseNumber(string $number): string
    {
        return (string) preg_replace('/-R\d+$/', '', $number);
    }
}
