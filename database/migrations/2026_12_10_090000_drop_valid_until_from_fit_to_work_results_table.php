<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Klinik tidak menetapkan masa berlaku hasil MCU: setelah hasil diserahkan,
 * tindak lanjut menjadi kewenangan perusahaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fit_to_work_results', function (Blueprint $table) {
            $table->dropColumn('valid_until');
        });
    }

    public function down(): void
    {
        Schema::table('fit_to_work_results', function (Blueprint $table) {
            $table->date('valid_until')->nullable()->after('follow_up_date');
        });
    }
};
