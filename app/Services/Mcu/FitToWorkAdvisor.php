<?php

namespace App\Services\Mcu;

use App\Enums\FitStatus;
use App\Enums\McuStation;
use App\Enums\ResultFlag;
use App\Models\PatientVisit;
use App\Models\VisitStation;

/**
 * Usulan kesimpulan Fit to Work dari hasil semua stasiun. Keputusan akhir tetap di dokter.
 */
class FitToWorkAdvisor
{
    /** Pilihan restriksi kerja (konteks tambang). */
    public const RESTRICTIONS = [
        'Tidak mengoperasikan alat berat',
        'Tidak bekerja di ketinggian',
        'Tidak bekerja di area bising > 85 dB tanpa APD ganda',
        'Tidak ditempatkan di underground',
        'Tidak shift malam',
        'Tidak pekerjaan pembedaan warna',
    ];

    /**
     * Saran tindak lanjut per stasiun yang bertemuan.
     *
     * @var array<string, string>
     */
    private const ADVICE = [
        'FIS' => 'Edukasi diet & aktivitas fisik; evaluasi ulang tanda vital.',
        'AUD' => 'Wajib APD telinga ganda (earplug + earmuff) di area > 85 dB; audiometri ulang 6 bulan.',
        'LAB' => 'Diet rendah lemak jenuh/gula; cek ulang laboratorium 3 bulan.',
        'MTA' => 'Tidak ditempatkan pada pekerjaan yang membutuhkan pembedaan warna (kabel, sinyal, peledakan).',
        'EKG' => 'Evaluasi lanjutan kardiovaskular sebelum pekerjaan berat.',
        'TRD' => 'Evaluasi lanjutan kardiovaskular sebelum pekerjaan berat.',
        'RAD' => 'Evaluasi lanjutan paru; gunakan masker debu standar.',
        'SPR' => 'Evaluasi fungsi paru lanjutan; gunakan respirator di area berdebu.',
        'NAR' => 'Hasil narkoba positif: tidak layak bekerja sampai evaluasi lanjutan.',
        'MAL' => 'Terapi malaria sesuai protokol sebelum kembali bekerja.',
    ];

    /**
     * @return array{decision: FitStatus, findings: array<int, array{station: string, label: string, result: string|null, flag: string}>, notes: string, followUpPoli: string|null, restrictions: array<int, string>}
     */
    public function suggest(PatientVisit $visit): array
    {
        $findings = $visit->stations
            ->filter(fn (VisitStation $station) => in_array($station->flag, [ResultFlag::Attention, ResultFlag::Critical], true))
            ->values();

        $physicalFindings = array_filter($visit->examination?->physical_findings ?? []);

        $decision = match (true) {
            $findings->contains(fn (VisitStation $s) => $s->station === McuStation::Narcotics && $s->flag === ResultFlag::Critical) => FitStatus::Unfit,
            $findings->contains(fn (VisitStation $s) => $s->flag === ResultFlag::Critical) => FitStatus::TemporaryUnfit,
            $findings->isNotEmpty() || $physicalFindings !== [] => FitStatus::FitWithNote,
            default => FitStatus::Fit,
        };

        $notes = $findings->map(fn (VisitStation $s) => self::ADVICE[$s->station->value] ?? null)->filter()->unique()->values()->all();

        if ($physicalFindings !== []) {
            $notes[] = 'Temuan pemeriksaan fisik: '.collect($physicalFindings)->map(fn ($note, $system) => "{$system} ({$note})")->join(', ').'.';
        }

        $followUpPoli = $findings->map(fn (VisitStation $s) => $s->station->followUpPoli())->filter()->first();

        return [
            'decision' => $decision,
            'findings' => $findings->map(fn (VisitStation $s) => [
                'station' => $s->station->value,
                'label' => $s->station->label(),
                'result' => $s->result,
                'flag' => $s->flag->value,
            ])->all(),
            'notes' => implode("\n", $notes),
            'followUpPoli' => $followUpPoli,
            'restrictions' => array_values(array_filter([
                $findings->contains(fn (VisitStation $s) => $s->station === McuStation::Audiometry) ? self::RESTRICTIONS[2] : null,
                $findings->contains(fn (VisitStation $s) => $s->station === McuStation::Eye) ? self::RESTRICTIONS[5] : null,
            ])),
        ];
    }
}
