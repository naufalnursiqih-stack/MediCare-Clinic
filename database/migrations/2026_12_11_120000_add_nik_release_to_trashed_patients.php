<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trashed_patients', function (Blueprint $table) {
            // NIK asli pasien yang dihapus permanen; di backend diganti NIK penanda agar NIK bisa dipakai daftar lagi.
            $table->string('original_nik', 32)->nullable()->after('medical_record_number');
            $table->timestamp('nik_released_at')->nullable()->after('purged_by');
        });
    }

    public function down(): void
    {
        Schema::table('trashed_patients', function (Blueprint $table) {
            $table->dropColumn(['original_nik', 'nik_released_at']);
        });
    }
};
