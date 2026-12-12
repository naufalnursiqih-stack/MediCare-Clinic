<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perusahaan yang dihapus dari CMS. Backend MEIDAC belum menyediakan hapus perusahaan,
 * jadi perusahaan dinonaktifkan di backend lalu disembunyikan di aplikasi ini (sama seperti paket).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archived_companies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->unique()->comment('id perusahaan di backend MEIDAC');
            $table->string('code', 50)->nullable();
            $table->string('name')->nullable();
            $table->string('archived_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archived_companies');
    }
};
