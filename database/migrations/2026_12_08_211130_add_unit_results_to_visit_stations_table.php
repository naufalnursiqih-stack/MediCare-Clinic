<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil dari dasbor unit penunjang: isian nakes dan bacaan dokter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_stations', function (Blueprint $table) {
            $table->json('measurements')->nullable()->after('flag')->comment('isian nakes (angka, form visus, nilai lab)');
            $table->text('nurse_notes')->nullable()->after('measurements');
            $table->string('performed_by')->nullable()->after('nurse_notes');
            $table->timestamp('submitted_at')->nullable()->after('performed_by');
            $table->string('reading', 40)->nullable()->after('submitted_at')->comment('kode kesimpulan dokter');
            $table->text('reading_notes')->nullable()->after('reading');
            $table->string('read_by')->nullable()->after('reading_notes');
            $table->timestamp('read_at')->nullable()->after('read_by');
        });
    }

    public function down(): void
    {
        Schema::table('visit_stations', function (Blueprint $table) {
            $table->dropColumn(['measurements', 'nurse_notes', 'performed_by', 'submitted_at', 'reading', 'reading_notes', 'read_by', 'read_at']);
        });
    }
};
