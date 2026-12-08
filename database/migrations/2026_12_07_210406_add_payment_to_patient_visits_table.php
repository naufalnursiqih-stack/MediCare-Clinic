<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembayaran langsung oleh pasien (MCU perorangan & Pelayanan Umum) beserta nomor kwitansinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->string('receipt_number', 40)->nullable()->unique()->after('consultation_fee');
            $table->string('payment_method', 20)->nullable()->after('receipt_number');
            $table->timestamp('paid_at')->nullable()->after('payment_method');
            $table->string('paid_by')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropUnique(['receipt_number']);
            $table->dropColumn(['receipt_number', 'payment_method', 'paid_at', 'paid_by']);
        });
    }
};
