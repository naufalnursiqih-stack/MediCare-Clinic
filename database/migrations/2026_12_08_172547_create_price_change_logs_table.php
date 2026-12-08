<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat perubahan harga & tarif: siapa (nama & role petugas), apa, harga lama → baru, dan alasannya.
 * Hanya ditambah, tidak pernah diubah atau dihapus lewat aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_change_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->index();
            $table->string('subject');
            $table->unsignedBigInteger('mcu_package_id')->nullable()->index();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->decimal('old_price', 14, 2)->nullable();
            $table->decimal('new_price', 14, 2)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('changed_by')->nullable();
            $table->string('changed_by_role', 30)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_change_logs');
    }
};
