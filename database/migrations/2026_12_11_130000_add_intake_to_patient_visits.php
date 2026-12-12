<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            // Didaftarkan FO tanpa tanda vital: nomor antrean sudah keluar, tanda vital & persetujuan saat dipanggil.
            $table->boolean('intake_pending')->default(false)->after('arrived_at');
            $table->timestamp('vitals_called_at')->nullable()->after('intake_pending');
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropColumn(['intake_pending', 'vitals_called_at']);
        });
    }
};
