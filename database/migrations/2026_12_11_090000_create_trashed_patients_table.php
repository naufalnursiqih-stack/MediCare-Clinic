<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sampah pasien (Super User). Backend MEIDAC tidak punya hapus/nonaktif pasien, jadi pasien
 * disembunyikan di aplikasi ini. Dari sampah: dipulihkan, atau riwayat kunjungan & transaksinya
 * di aplikasi ini dihapus permanen (data utama pasien tetap di backend).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trashed_patients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id')->unique()->comment('id pasien di backend MEIDAC');
            $table->string('name')->nullable();
            $table->string('medical_record_number', 50)->nullable();
            $table->string('reason', 500);
            $table->string('trashed_by')->nullable();
            $table->timestamp('purged_at')->nullable()->comment('Riwayat kunjungan & transaksi sudah dihapus permanen');
            $table->string('purged_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trashed_patients');
    }
};
