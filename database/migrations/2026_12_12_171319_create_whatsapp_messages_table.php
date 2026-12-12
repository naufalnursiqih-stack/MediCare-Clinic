<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat pesan WhatsApp otomatis ke pasien (panggilan antrean, susulan/rujukan, hasil MCU, rujukan Fit to Work).
     */
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('patient_visit_id')->nullable()->index();
            $table->unsignedBigInteger('visit_station_id')->nullable();
            $table->string('phone', 20)->nullable()->comment('format 62xxxxxxxxxx');
            $table->string('type', 30)->comment('CALL | FOLLOW_UP | REFERRAL | RESULT_READY | FIT_REFERRAL');
            $table->text('message');
            $table->string('status', 20)->comment('SENT | FAILED | SKIPPED');
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['patient_visit_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
