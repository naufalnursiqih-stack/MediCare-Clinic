<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keputusan uji coba 1 (Front Office):
 * - FO-4: isi pemeriksaan & harga bisa disesuaikan per kunjungan tanpa mengubah paket.
 *   `examinations` = daftar pemeriksaan kunjungan ini (salinan saat didaftarkan),
 *   `examination_changes` = item yang ditambah/dikurangi dari paket,
 *   `original_package_price` + `price_change_reason` = harga paket sebelum diubah FO dan alasannya (tampil di invoice).
 * - FO-2: consent yang diteruskan ke resume dipilih per kunjungan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->json('examinations')->nullable();
            $table->json('examination_changes')->nullable();
            $table->decimal('original_package_price', 14, 2)->nullable();
            $table->string('price_change_reason', 500)->nullable();
        });

        Schema::table('visit_consents', function (Blueprint $table) {
            $table->boolean('forwarded_to_resume')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('visit_consents', function (Blueprint $table) {
            $table->dropColumn('forwarded_to_resume');
        });

        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropColumn(['examinations', 'examination_changes', 'original_package_price', 'price_change_reason']);
        });
    }
};
