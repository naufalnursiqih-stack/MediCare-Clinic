<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resume MCU: keputusan Fit to Work dokter dan sertifikatnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fit_to_work_results', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('patient_visit_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('decision', 20)->comment('FIT | FIT_WITH_NOTE | TEMPORARY_UNFIT | UNFIT');
            $table->string('suggested_decision', 20)->nullable();
            $table->json('restrictions')->nullable();
            $table->text('notes')->nullable();
            $table->string('follow_up_poli')->nullable();
            $table->date('follow_up_date')->nullable()->index();
            $table->date('valid_until');
            $table->string('certificate_number')->unique();
            $table->string('decided_by')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fit_to_work_results');
    }
};
