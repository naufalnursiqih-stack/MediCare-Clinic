<?php

namespace App\Http\Resources;

use App\Models\VisitStation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu pekerjaan di dasbor unit penunjang: stasiun pasien beserta ringkasan kunjungannya.
 *
 * @mixin VisitStation
 */
class UnitWorkItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $visit = $this->visit;

        return [
            'id' => $this->id,
            ...$this->station->toArray(),
            'status' => $this->status->value,
            'flag' => $this->flag?->value,
            'result' => $this->result,
            'performedBy' => $this->performed_by,
            'submittedAt' => $this->submitted_at?->toIso8601String(),
            'readBy' => $this->read_by,
            'readAt' => $this->read_at?->toIso8601String(),
            'startedAt' => $this->started_at?->toIso8601String(),
            'finishedAt' => $this->finished_at?->toIso8601String(),
            'attachmentsCount' => (int) ($this->attachments_count ?? 0),
            // Alasan pasien belum bisa dipanggil di sini (antrean dinamis): sedang di unit lain, menunggu lab, jeda treadmill, ...
            'busyAt' => $this->resource->getAttribute('queue_block'),
            // Peringatan tekanan darah untuk treadmill.
            'alert' => $this->resource->getAttribute('queue_alert'),
            'calledAt' => $this->called_at?->toIso8601String(),
            // No. Lab / No. Radiologi (LAB-/RAD-YYMMDD####).
            'documentNumber' => $this->document_number,
            'notPerformedReason' => $this->not_performed_reason,
            'followUpPlan' => $this->follow_up_plan,
            'visit' => [
                'id' => $visit->id,
                'visitDate' => $visit->visit_date->toDateString(),
                'queueNumber' => $visit->queue_number,
                'patientName' => $visit->patient_name,
                'medicalRecordNumber' => $visit->medical_record_number,
                'nik' => $visit->nik,
                'birthDate' => $visit->birth_date?->toDateString(),
                'gender' => $visit->gender,
                'age' => $visit->birth_date?->age,
                'companyName' => $visit->company_name,
                'jobPosition' => $visit->job_position,
                'workArea' => $visit->work_area,
                'packageName' => $visit->mcu_package_name,
            ],
        ];
    }
}
