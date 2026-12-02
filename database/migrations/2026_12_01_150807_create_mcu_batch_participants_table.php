<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peserta rombongan MCU dari file yang diunggah. Saat peserta datang (check-in),
 * kunjungan dibuat dan dihubungkan lewat patient_visit_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcu_batch_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mcu_batch_id')->constrained()->cascadeOnDelete();
            $table->string('nik', 16);
            $table->string('full_name');
            $table->string('gender', 1)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('job_position')->nullable();
            $table->string('work_area', 20)->nullable();
            $table->string('employee_number')->nullable();
            $table->string('phone', 30)->nullable();
            $table->foreignUuid('patient_visit_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamps();

            $table->unique(['mcu_batch_id', 'nik']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcu_batch_participants');
    }
};
