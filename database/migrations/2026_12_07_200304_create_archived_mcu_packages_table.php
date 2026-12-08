<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket MCU yang dihapus dari CMS. Backend MEIDAC belum menyediakan hapus paket,
 * jadi paket dinonaktifkan di backend lalu disembunyikan di aplikasi ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archived_mcu_packages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mcu_package_id')->unique()->comment('id paket di backend MEIDAC');
            $table->string('code', 50)->nullable();
            $table->string('name')->nullable();
            $table->string('archived_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archived_mcu_packages');
    }
};
