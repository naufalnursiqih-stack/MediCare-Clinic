<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda paket umum/perorangan: hanya paket bertanda ini yang ditawarkan
 * ke pasien yang perusahaannya tidak punya kontrak paket MCU.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcu_package_addons', function (Blueprint $table) {
            $table->boolean('is_general')->default(false)->after('visus_price');
        });
    }

    public function down(): void
    {
        Schema::table('mcu_package_addons', function (Blueprint $table) {
            $table->dropColumn('is_general');
        });
    }
};
