<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form anamnesa & pemeriksaan fisik mengikuti formulir lama (per bagian, per item),
 * serta pencatat antropometri yang kini diukur di Front Office saat registrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcu_examinations', function (Blueprint $table) {
            $table->string('measured_by')->nullable()->after('temperature')->comment('Petugas Front Office yang mengukur antropometri');
            $table->timestamp('measured_at')->nullable()->after('measured_by');

            // {"keluhan.demam": {"value": "Ada", "note": "..."}}
            $table->json('anamnesis')->nullable()->after('complaint');

            // {"mata.katarak": {"value": "Ada", "side": "Kanan", "note": "..."}}
            $table->json('physical_exam')->nullable()->after('physical_findings');
            $table->json('odontogram')->nullable()->after('physical_exam');
            $table->text('other_notes')->nullable()->after('odontogram');
            $table->date('control_date')->nullable()->after('other_notes');
        });
    }

    public function down(): void
    {
        Schema::table('mcu_examinations', function (Blueprint $table) {
            $table->dropColumn(['measured_by', 'measured_at', 'anamnesis', 'physical_exam', 'odontogram', 'other_notes', 'control_date']);
        });
    }
};
