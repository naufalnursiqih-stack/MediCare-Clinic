<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket khusus perusahaan: paket milik satu perusahaan tidak ditawarkan ke perusahaan lain
 * maupun ke pasien perorangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcu_package_addons', function (Blueprint $table) {
            $table->unsignedBigInteger('owner_company_id')->nullable()->after('is_general')->comment('id perusahaan di backend MEIDAC');
            $table->string('owner_company_name')->nullable()->after('owner_company_id');
            $table->index('owner_company_id');
        });
    }

    public function down(): void
    {
        Schema::table('mcu_package_addons', function (Blueprint $table) {
            $table->dropIndex(['owner_company_id']);
            $table->dropColumn(['owner_company_id', 'owner_company_name']);
        });
    }
};
