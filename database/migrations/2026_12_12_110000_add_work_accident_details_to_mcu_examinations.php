<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcu_examinations', function (Blueprint $table) {
            // Rincian kecelakaan kerja bila anamnesa okupasi dijawab "Ya".
            $table->json('work_accident_details')->nullable()->after('work_accident');
        });
    }

    public function down(): void
    {
        Schema::table('mcu_examinations', function (Blueprint $table) {
            $table->dropColumn('work_accident_details');
        });
    }
};
