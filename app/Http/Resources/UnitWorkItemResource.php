<?php

namespace App\Http\Resources;

use App\Enums\StationStatus;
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
            // Stasiun lain tempat pasien sedang diperiksa; pasien belum bisa dipanggil di sini.
            'busyAt' => $visit->relationLoaded('stations')
                ? $visit->stations->first(fn (VisitStation $other) => $other->id !== $this->id && $other->status === StationStatus::InProgress)?->station->label()
                : null,
            'visit' => [
                'id' => $visit->id,
                'visitDate' => $visit->visit_date->toDateString(),
                'queueNumber' => $visit->queue_number,
                'patientName' => $visit->patient_name,
                'medicalRecordNumber' => $visit->medical_record_number,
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
