<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rute stasiun pemeriksaan peserta MCU beserta ringkasan hasilnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_stations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('patient_visit_id')->constrained()->cascadeOnDelete();
            $table->string('station', 10)->comment('FIS | MTA | LAB | NAR | RAD | SPR | AUD | EKG | TRD | MAL');
            $table->unsignedSmallInteger('sequence');
            $table->string('status', 20)->default('WAITING')->index();
            $table->text('result')->nullable();
            $table->string('flag', 20)->nullable()->comment('NORMAL | ATTENTION | CRITICAL');
            $table->string('recorded_by')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['patient_visit_id', 'station']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_stations');
    }
};
