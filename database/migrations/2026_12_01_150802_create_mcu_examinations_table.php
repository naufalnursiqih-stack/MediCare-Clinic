<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemeriksaan di Poli MCU: triage & antropometri, anamnesa okupasi, pemeriksaan fisik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcu_examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('patient_visit_id')->unique()->constrained()->cascadeOnDelete();

            // Triage & antropometri
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->decimal('weight_kg', 5, 1)->nullable();
            $table->decimal('waist_cm', 5, 1)->nullable();
            $table->unsignedSmallInteger('systolic')->nullable();
            $table->unsignedSmallInteger('diastolic')->nullable();
            $table->unsignedSmallInteger('pulse')->nullable();
            $table->unsignedSmallInteger('respiration')->nullable();
            $table->decimal('temperature', 4, 1)->nullable();

            // Anamnesa okupasi
            $table->json('exposures')->nullable();
            $table->string('ppe_usage', 20)->nullable();
            $table->string('work_accident', 20)->nullable();
            $table->string('smoking', 20)->nullable();
            $table->string('alcohol', 20)->nullable();
            $table->json('medical_history')->nullable();
            $table->text('complaint')->nullable();

            // Pemeriksaan fisik: hanya sistem yang abnormal, {"Paru": "ronki basah"}
            $table->json('physical_findings')->nullable();

            $table->string('examined_by')->nullable();
            $table->timestamp('examined_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcu_examinations');
    }
};
