<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal kontrol pasien: dibuat manual oleh petugas atau otomatis dari rujukan Fit to Work.
 * Saat pasien datang, check-in membuat kunjungan Kontrol (antrean K-xxx).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('control_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id')->nullable()->index();
            $table->string('patient_name');
            $table->string('medical_record_number')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('poli', 100);
            $table->date('control_date')->index();
            $table->string('reason', 500)->nullable();
            $table->string('source', 20);
            $table->foreignUuid('source_visit_id')->nullable()->unique()->constrained('patient_visits')->nullOnDelete();
            $table->foreignUuid('patient_visit_id')->nullable()->constrained('patient_visits')->nullOnDelete();
            $table->timestamp('checked_in_at')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('control_schedules');
    }
};
