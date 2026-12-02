<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rombongan MCU: pendaftaran kolektif karyawan dari satu perusahaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcu_batches', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->unsignedBigInteger('company_id')->index();
            $table->string('company_name');
            $table->date('scheduled_date')->index();
            $table->string('mcu_type', 20);
            $table->string('pic')->nullable();
            $table->string('note')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcu_batches');
    }
};
