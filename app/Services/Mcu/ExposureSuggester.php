<?php

namespace App\Services\Mcu;

/**
 * Menebak paparan kerja dari jabatan & area kerja untuk anamnesa okupasi.
 * Dokter tetap bisa menambah atau menghapus pilihan.
 */
class ExposureSuggester
{
    public const EXPOSURES = ['Debu', 'Bising', 'Getaran', 'Kimia', 'Panas', 'Ruang terbatas', 'Ketinggian', 'Ergonomi', 'Shift malam'];

    /**
     * Pola jabatan → paparan.
     *
     * @var array<string, array<int, string>>
     */
    private const BY_JOB = [
        'operator|driver|dump|excavator|bulldozer|truck' => ['Debu', 'Bising', 'Getaran', 'Ergonomi', 'Shift malam'],
        'mekanik|mechanic|millwright|teknisi|welder|helper|civil' => ['Debu', 'Bising', 'Ergonomi'],
        'safety|supervisor|foreman|manajer|manager|flagman|crew' => ['Debu', 'Bising', 'Panas'],
        'analis|lab' => ['Kimia'],
        'admin|translator|control|waitress|divisi' => ['Ergonomi'],
        'blaster|peledak' => ['Debu', 'Bising', 'Kimia'],
    ];

    /**
     * @return array<int, string>
     */
    public function suggest(?string $jobPosition, ?string $workArea): array
    {
        $exposures = [];
        $job = strtolower((string) $jobPosition);

        if (strtoupper((string) $workArea) === 'UNDERGROUND') {
            array_push($exposures, 'Debu', 'Bising', 'Panas', 'Ruang terbatas');
        }

        foreach (self::BY_JOB as $pattern => $items) {
            if (preg_match('/'.$pattern.'/', $job)) {
                array_push($exposures, ...$items);
            }
        }

        $exposures = array_values(array_unique($exposures));

        return $exposures !== [] ? $exposures : ['Debu'];
    }
}
