<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambahan pemeriksaan Treadmill per kunjungan (otomatis untuk umur 30 tahun ke atas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->boolean('includes_treadmill')->default(false)->after('package_price');
            $table->decimal('treadmill_price', 12, 2)->nullable()->after('includes_treadmill')->comment('Null bila treadmill sudah termasuk paket');
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropColumn(['includes_treadmill', 'treadmill_price']);
        });
    }
};
