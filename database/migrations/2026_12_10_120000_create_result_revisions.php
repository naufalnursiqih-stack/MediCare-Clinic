<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi hasil setelah resume (keputusan diskusi A4):
 * - setiap unit hanya merevisi pemeriksaan yang dikerjakannya, wajib alasan → station_revisions;
 * - kunjungan yang direvisi setelah sertifikat terbit ditandai "perlu ditinjau ulang" untuk Poli MCU;
 * - sertifikat yang diganti disimpan di certificate_histories dengan status DICABUT,
 *   sertifikat baru bernomor -R1, -R2, ...;
 * - penanda "sudah diserahkan ke perusahaan".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('station_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_station_id')->constrained()->cascadeOnDelete();
            $table->uuid('patient_visit_id')->index();
            $table->string('role', 20)->comment('NURSE | DOCTOR');
            $table->string('reason', 500);
            $table->json('before')->nullable();
            $table->string('revised_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('patient_visits', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable()->comment('Hasil direvisi setelah sertifikat terbit');
            $table->string('review_reason', 500)->nullable();
        });

        Schema::table('fit_to_work_results', function (Blueprint $table) {
            $table->unsignedSmallInteger('revision')->default(0);
            $table->timestamp('handed_over_at')->nullable()->comment('Sudah diserahkan ke perusahaan');
            $table->string('handed_over_by')->nullable();
        });

        // No. Lab / No. Radiologi: LAB-YYMMDD#### / RAD-YYMMDD#### (urut harian).
        Schema::table('visit_stations', function (Blueprint $table) {
            $table->string('document_number', 20)->nullable()->unique();
        });

        // A10: dokter boleh mengukur ulang tensi; hasil dokter menjadi patokan, hasil FO tetap disimpan.
        Schema::table('mcu_examinations', function (Blueprint $table) {
            $table->unsignedSmallInteger('fo_systolic')->nullable();
            $table->unsignedSmallInteger('fo_diastolic')->nullable();
            $table->string('bp_rechecked_by')->nullable();
        });

        Schema::create('certificate_histories', function (Blueprint $table) {
            $table->id();
            $table->uuid('patient_visit_id')->index();
            $table->string('certificate_number');
            $table->string('decision', 30);
            $table->json('restrictions')->nullable();
            $table->text('notes')->nullable();
            $table->string('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('handed_over_at')->nullable();
            $table->timestamp('revoked_at');
            $table->string('revoked_by')->nullable();
            $table->string('revoke_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_histories');

        Schema::table('mcu_examinations', function (Blueprint $table) {
            $table->dropColumn(['fo_systolic', 'fo_diastolic', 'bp_rechecked_by']);
        });

        Schema::table('visit_stations', function (Blueprint $table) {
            $table->dropUnique(['document_number']);
            $table->dropColumn('document_number');
        });

        Schema::table('fit_to_work_results', function (Blueprint $table) {
            $table->dropColumn(['revision', 'handed_over_at', 'handed_over_by']);
        });

        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropColumn(['review_requested_at', 'review_reason']);
        });

        Schema::dropIfExists('station_revisions');
    }
};
