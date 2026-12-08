<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tes narkoba (NAR) dan malaria (MAL) kini bagian dari stasiun Laboratorium (LAB).
 * Kunjungan yang sudah punya baris LAB: baris NAR/MAL dihapus.
 * Kunjungan tanpa baris LAB: baris NAR/MAL pertama diubah menjadi LAB, sisanya dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        $legacyRows = DB::table('visit_stations')
            ->whereIn('station', ['NAR', 'MAL'])
            ->orderBy('sequence')
            ->get(['id', 'patient_visit_id']);

        foreach ($legacyRows->groupBy('patient_visit_id') as $visitId => $rows) {
            $hasLaboratory = DB::table('visit_stations')
                ->where('patient_visit_id', $visitId)
                ->where('station', 'LAB')
                ->exists();

            $ids = $rows->pluck('id');

            if (! $hasLaboratory) {
                DB::table('visit_stations')->where('id', $ids->shift())->update(['station' => 'LAB']);
            }

            if ($ids->isNotEmpty()) {
                DB::table('visit_stations')->whereIn('id', $ids)->delete();
            }
        }
    }

    /**
     * Penggabungan tidak bisa dibalik: asal baris LAB tidak disimpan.
     */
    public function down(): void {}
};
