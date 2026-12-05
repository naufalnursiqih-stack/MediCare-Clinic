<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemeriksaan dokter di Poli Umum: anamnesis, pemeriksaan fisik, diagnosis, tindakan & resep.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('general_consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('patient_visit_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('complaint');
            $table->text('illness_history')->nullable();
            $table->text('physical_exam')->nullable();
            $table->string('diagnosis');
            $table->text('therapy')->nullable();
            $table->text('prescription')->nullable();
            $table->text('notes')->nullable();
            $table->string('examined_by')->nullable();
            $table->timestamp('examined_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('general_consultations');
    }
};
