<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto wajah pasien dari kamera (portal atau Front Office).
 *
 * Disimpan di database sebagai data URL JPEG kecil karena backend MEIDAC belum punya
 * endpoint foto dan disk server Vercel tidak permanen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_photos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_id')->unique()->comment('ID pasien di backend MEIDAC');
            $table->longText('photo')->comment('data:image/jpeg;base64,...');
            $table->string('taken_by')->nullable()->comment('Nama petugas, atau null bila diambil pasien sendiri');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_photos');
    }
};
