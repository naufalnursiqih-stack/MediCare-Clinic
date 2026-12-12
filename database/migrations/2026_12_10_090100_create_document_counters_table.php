<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penghitung nomor (antrean, invoice, kwitansi, sertifikat, rombongan).
 * Satu baris per jenis nomor & periode, dikunci saat diambil agar nomor tidak pernah kembar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_counters', function (Blueprint $table) {
            $table->string('key', 100)->primary()->comment('contoh: queue:2026-12-10:MCU, invoice:2026');
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_counters');
    }
};
