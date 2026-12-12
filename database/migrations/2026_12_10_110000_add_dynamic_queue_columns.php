<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Antrean dinamis (keputusan diskusi A3/A4):
 * - nomor antrean terbit saat pasien tiba (QR klinik) → arrived_at;
 * - stasiun "Dipanggil" dicadangkan beberapa menit → called_at;
 * - pasien yang tidak datang dipindah ke akhir antrean unit → requeued_at;
 * - pemeriksaan yang ada di paket tetapi tidak bisa dikerjakan → not_performed_reason + follow_up_plan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->timestamp('arrived_at')->nullable()->after('consented_at')->comment('Pasien tiba di klinik (QR kedatangan / ditandai FO)');
            $table->index(['visit_date', 'status']);
            $table->index(['visit_date', 'purpose']);
        });

        Schema::table('visit_stations', function (Blueprint $table) {
            $table->timestamp('called_at')->nullable()->after('started_at');
            $table->timestamp('requeued_at')->nullable()->after('called_at')->comment('Tidak hadir saat dipanggil: pindah ke akhir antrean unit');
            $table->string('not_performed_reason', 255)->nullable()->after('requeued_at');
            $table->string('follow_up_plan', 20)->nullable()->after('not_performed_reason')->comment('SUSULAN | RUJUKAN | TIDAK_ADA');
        });
    }

    public function down(): void
    {
        Schema::table('visit_stations', function (Blueprint $table) {
            $table->dropColumn(['called_at', 'requeued_at', 'not_performed_reason', 'follow_up_plan']);
        });

        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropIndex(['visit_date', 'status']);
            $table->dropIndex(['visit_date', 'purpose']);
            $table->dropColumn('arrived_at');
        });
    }
};
