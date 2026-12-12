<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fit_to_work_results', function (Blueprint $table) {
            // Isian Resume Medis & Ringkasan (hasil per unit, saran & motivasi) untuk laporan PDF.
            $table->json('medical_summary')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('fit_to_work_results', function (Blueprint $table) {
            $table->dropColumn('medical_summary');
        });
    }
};
