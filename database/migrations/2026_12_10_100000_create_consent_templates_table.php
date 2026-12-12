<?php

use App\Support\DefaultConsentTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master Consent: isi dokumen persetujuan dikelola Super User, berversi.
 * Mengubah isi = membuat versi baru; versi lama tetap tersimpan karena dirujuk persetujuan pasien.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->comment('kode dokumen, contoh: mcu, hiv, narkoba, umum, pelepasan');
            $table->unsignedInteger('version')->default(1);
            $table->json('purposes')->comment('["MCU"], ["GENERAL"], atau keduanya');
            $table->json('company_ids')->nullable()->comment('null = semua perusahaan; isi = khusus perusahaan tertentu (mis. owner & kontraktornya)');
            $table->boolean('is_required')->default(true);
            $table->string('frequency', 20)->default('EVERY_VISIT')->comment('EVERY_VISIT | YEARLY');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('content')->comment('label, pageTitle, documentTitle, letterTitle, shortTitle, summary, intro, preamble, clauses, numbered, closing, note');
            $table->string('status', 20)->default('ACTIVE')->comment('ACTIVE | INACTIVE');
            $table->string('created_by')->nullable();
            $table->timestamps();

            $table->unique(['key', 'version']);
        });

        foreach (DefaultConsentTemplates::all() as $template) {
            DB::table('consent_templates')->insert([
                ...$template,
                'version' => 1,
                'purposes' => json_encode($template['purposes']),
                'content' => json_encode($template['content']),
                'status' => 'ACTIVE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('visit_consents', function (Blueprint $table) {
            $table->foreignId('consent_template_id')->nullable()->after('document')->constrained()->nullOnDelete();
            $table->unsignedInteger('template_version')->nullable()->after('consent_template_id');
            $table->string('signed_via', 20)->default('PORTAL')->after('decided_at')->comment('PORTAL | FRONT_OFFICE');
            $table->string('decided_by')->nullable()->after('signed_via')->comment('Nama petugas bila ditandatangani di meja FO');
        });

        Schema::create('visit_consent_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('patient_visit_id')->constrained()->cascadeOnDelete();
            $table->string('action', 30)->comment('SIGNED | QUESTION | RETURNED | SIGNED_AT_FO | CANCELLED | EXPIRED');
            $table->string('note', 500)->nullable();
            $table->string('actor')->nullable()->comment('Nama petugas; null = pasien / sistem');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_consent_logs');

        Schema::table('visit_consents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consent_template_id');
            $table->dropColumn(['template_version', 'signed_via', 'decided_by']);
        });

        Schema::dropIfExists('consent_templates');
    }
};
