<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanggung biaya kunjungan karyawan perusahaan: true = dibayar sendiri di kasir, false = invoice perusahaan,
 * null = bawaan jenis kunjungan (MCU & Kontrol → invoice perusahaan, Pelayanan Umum → bayar sendiri).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->boolean('is_self_pay')->nullable()->after('company_invoice_id')->comment('null = bawaan jenis kunjungan');
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropColumn('is_self_pay');
        });
    }
};
