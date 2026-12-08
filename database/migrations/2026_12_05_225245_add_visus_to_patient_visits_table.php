<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambahan pemeriksaan Visus per kunjungan (bila diaktifkan pada paket MCU).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->boolean('includes_visus')->default(false)->after('treadmill_price');
            $table->decimal('visus_price', 12, 2)->nullable()->after('includes_visus')->comment('Null bila visus sudah termasuk paket');
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropColumn(['includes_visus', 'visus_price']);
        });
    }
};
