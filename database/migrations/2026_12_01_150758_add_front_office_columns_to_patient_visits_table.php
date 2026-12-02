<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kunjungan dipakai bersama oleh portal pasien dan Front Office.
 *
 * Kolom tambahan menyimpan salinan data pasien (snapshot) saat kunjungan dibuat,
 * jenis MCU, paket, dan penjamin — data yang belum disediakan backend MEIDAC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->unsignedBigInteger('patient_id')->nullable()->change();

            $table->string('source', 20)->default('PORTAL')->after('id')->comment('PORTAL | FRONT_OFFICE | BATCH');
            $table->string('medical_record_number', 50)->nullable()->after('patient_name');
            $table->string('nik', 16)->nullable()->index()->after('medical_record_number');
            $table->string('gender', 1)->nullable()->after('nik');
            $table->date('birth_date')->nullable()->after('gender');
            $table->string('phone', 30)->nullable()->after('birth_date');
            $table->unsignedBigInteger('company_id')->nullable()->index()->after('phone');
            $table->string('company_name')->nullable()->after('company_id');
            $table->string('job_position')->nullable()->after('company_name');
            $table->string('work_area', 20)->nullable()->after('job_position')->comment('SURFACE | UNDERGROUND');

            $table->string('mcu_type', 20)->nullable()->after('purpose');
            $table->unsignedBigInteger('mcu_package_id')->nullable()->after('mcu_type');
            $table->string('mcu_package_name')->nullable()->after('mcu_package_id');
            $table->decimal('package_price', 14, 2)->nullable()->after('mcu_package_name');
            $table->string('destination_poli')->nullable()->after('package_price');
            $table->text('complaint')->nullable()->after('destination_poli');

            $table->timestamp('registered_at')->nullable()->after('consented_at');
            $table->timestamp('finished_at')->nullable()->after('registered_at');
        });
    }

    public function down(): void
    {
        Schema::table('patient_visits', function (Blueprint $table) {
            $table->dropIndex(['nik']);
            $table->dropIndex(['company_id']);
            $table->dropColumn([
                'source', 'medical_record_number', 'nik', 'gender', 'birth_date', 'phone', 'company_id', 'company_name',
                'job_position', 'work_area', 'mcu_type', 'mcu_package_id', 'mcu_package_name', 'package_price',
                'destination_poli', 'complaint', 'registered_at', 'finished_at',
            ]);
        });
    }
};
