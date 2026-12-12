<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laboratorium dua langkah: pengambilan sampel di awal (pasien langsung lanjut ke unit lain),
 * input hasil oleh analis belakangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_stations', function (Blueprint $table) {
            $table->timestamp('sample_taken_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visit_stations', function (Blueprint $table) {
            $table->dropColumn('sample_taken_at');
        });
    }
};
