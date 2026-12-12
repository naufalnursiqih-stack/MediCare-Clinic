<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_stations', function (Blueprint $table) {
            // Isian bacaan dokter per unit (mis. Audiometri: Auris Dextra & Auris Sinistra).
            $table->json('reading_fields')->nullable()->after('reading_notes');
        });
    }

    public function down(): void
    {
        Schema::table('visit_stations', function (Blueprint $table) {
            $table->dropColumn('reading_fields');
        });
    }
};
