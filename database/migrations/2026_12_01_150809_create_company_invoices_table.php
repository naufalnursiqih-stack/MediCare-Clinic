<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corporate invoice: tagihan massal ke perusahaan dari kunjungan MCU yang selesai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->unsignedBigInteger('company_id')->index();
            $table->string('company_name');
            $table->string('period', 7)->comment('YYYY-MM');
            $table->json('lines');
            $table->unsignedInteger('participants_count');
            $table->decimal('total', 14, 2);
            $table->string('status', 20)->default('ISSUED');
            $table->date('issued_at');
            $table->date('due_at');
            $table->date('paid_at')->nullable();
            $table->string('issued_by')->nullable();
            $table->timestamps();
        });

        Schema::table('patient_visits', function (Blueprint $table) {
            $table->foreignId('company_invoice_id')->nullable()->after('package_price')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_invoice_id');
        });

        Schema::dropIfExists('company_invoices');
    }
};
