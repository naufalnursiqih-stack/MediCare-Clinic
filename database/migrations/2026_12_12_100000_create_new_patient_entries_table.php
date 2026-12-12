<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pasien baru hari ini untuk Pendaftaran FO (dulu di cache, hilang saat cache dibersihkan).
        Schema::create('new_patient_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id');
            $table->date('entry_date')->index();
            $table->string('name');
            $table->string('medical_record_number')->nullable();
            $table->string('nik', 32)->nullable();
            $table->string('company')->nullable();
            $table->timestamps();
            $table->unique(['patient_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('new_patient_entries');
    }
};
