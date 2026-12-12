<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Login pasien dengan NIK atau No. HP. Backend MEIDAC hanya menerima email,
     * jadi aplikasi ini menyimpan pasangan NIK / No. HP → email akun portal.
     */
    public function up(): void
    {
        Schema::create('patient_login_identities', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique()->comment('email akun portal di backend MEIDAC');
            $table->unsignedBigInteger('patient_id')->nullable()->index()->comment('id pasien di backend MEIDAC');
            $table->string('nik', 32)->nullable()->index();
            $table->string('phone', 20)->nullable()->index()->comment('hanya angka, diawali 0');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_login_identities');
    }
};
