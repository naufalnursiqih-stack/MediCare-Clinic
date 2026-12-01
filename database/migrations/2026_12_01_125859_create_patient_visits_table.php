<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kunjungan pasien (tujuan → persetujuan → antrean).
 *
 * Backend MEIDAC Fase 1 belum menyediakan endpoint kunjungan, jadi data ini
 * disimpan sementara di database aplikasi ini. Pasien dirujuk lewat ID dari backend.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('patient_id')->index()->comment('ID pasien di backend MEIDAC');
            $table->string('patient_name')->nullable();
            $table->string('purpose', 20)->comment('MCU | GENERAL');
            $table->string('status', 30)->default('WAITING_CONSENT')->comment('WAITING_CONSENT | WAITING_REGISTRATION');
            $table->date('visit_date');
            $table->unsignedInteger('queue_sequence')->nullable();
            $table->string('queue_number', 20)->nullable();
            $table->longText('signature')->nullable()->comment('Tanda tangan digital (data URL PNG)');
            $table->timestamp('consented_at')->nullable();
            $table->timestamps();

            $table->unique(['visit_date', 'purpose', 'queue_sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_visits');
    }
};
