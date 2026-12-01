<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keputusan pasien per dokumen persetujuan (mcu, hiv, narkoba).
 * Setuju maupun tidak setuju sama-sama dicatat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('patient_visit_id')->constrained()->cascadeOnDelete();
            $table->string('document', 20)->comment('mcu | hiv | narkoba');
            $table->string('decision', 20)->comment('AGREE | DISAGREE');
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->unique(['patient_visit_id', 'document']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_consents');
    }
};
