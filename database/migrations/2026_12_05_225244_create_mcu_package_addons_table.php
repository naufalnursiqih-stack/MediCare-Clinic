<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemeriksaan tambahan per paket MCU (Treadmill, Visus) beserta harganya.
 * Paket disimpan di backend MEIDAC; tabel ini hanya menyimpan pengaturan tambahan per id paket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcu_package_addons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mcu_package_id')->unique()->comment('id paket di backend MEIDAC');
            $table->boolean('treadmill_enabled')->default(false);
            $table->decimal('treadmill_price', 12, 2)->nullable();
            $table->boolean('visus_enabled')->default(false);
            $table->decimal('visus_price', 12, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcu_package_addons');
    }
};
