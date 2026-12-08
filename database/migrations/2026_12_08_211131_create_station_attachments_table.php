<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * File hasil pemeriksaan unit (foto/PDF) yang diunggah nakes.
 * Disimpan di database (base64) seperti foto pasien, karena hosting tidak punya penyimpanan file permanen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('station_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_station_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->string('mime_type', 60);
            $table->unsignedInteger('size')->comment('byte');
            $table->longText('content')->comment('isi file, base64');
            $table->string('uploaded_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('station_attachments');
    }
};
