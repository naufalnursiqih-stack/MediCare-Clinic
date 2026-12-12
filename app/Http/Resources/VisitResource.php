<?php

namespace App\Http\Resources;

use App\Models\PatientVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kunjungan untuk halaman CMS (Front Office & Poli MCU).
 *
 * @mixin PatientVisit
 */
class VisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'queueNumber' => $this->queue_number,
            'purpose' => $this->purpose->value,
            'purposeLabel' => $this->purpose->label(),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'visitDate' => $this->visit_date->toDateString(),
            'registeredAt' => $this->registered_at?->toIso8601String(),
            'arrivedAt' => $this->arrived_at?->toIso8601String(),
            // Tanda vital & persetujuan menunggu dipanggil (didaftarkan tanpa tanda vital).
            'intakePending' => (bool) $this->intake_pending,
            'vitalsCalledAt' => $this->vitals_called_at?->toIso8601String(),
            'patient' => [
                'id' => $this->patient_id,
                'name' => $this->patient_name,
                'medicalRecordNumber' => $this->medical_record_number,
                'nik' => $this->nik,
                'gender' => $this->gender,
                'birthDate' => $this->birth_date?->toDateString(),
                'age' => $this->birth_date?->age,
                'phone' => $this->phone,
                'companyId' => $this->company_id,
                'companyName' => $this->company_name,
                'jobPosition' => $this->job_position,
                'workArea' => $this->work_area,
            ],
            'mcuType' => $this->mcu_type?->value,
            'mcuTypeLabel' => $this->mcu_type?->label(),
            'packageId' => $this->mcu_package_id,
            'packageName' => $this->mcu_package_name,
            'packagePrice' => $this->package_price !== null ? (float) $this->package_price : null,
            'includesTreadmill' => $this->includes_treadmill,
            'treadmillPrice' => $this->treadmill_price !== null ? (float) $this->treadmill_price : null,
            'includesVisus' => $this->includes_visus,
            'visusPrice' => $this->visus_price !== null ? (float) $this->visus_price : null,
            'consultationFee' => $this->consultation_fee !== null ? (float) $this->consultation_fee : null,
            'totalPrice' => $this->totalPrice(),
            'hasMeasurements' => $this->whenLoaded('examination', fn () => (bool) $this->examination?->hasMeasurements()),
            'destinationPoli' => $this->destination_poli,
            'complaint' => $this->complaint,
            // Persetujuan (consent) sudah ditandatangani pasien, di portal atau di meja FO.
            'consentSigned' => $this->consented_at !== null,
            'progress' => $this->whenLoaded('stations', fn () => $this->progress()),
            'stations' => VisitStationResource::collection($this->whenLoaded('stations')),
            'consultation' => $this->whenLoaded('consultation', fn () => $this->consultation ? [
                'diagnosis' => $this->consultation->diagnosis,
                'examinedBy' => $this->consultation->examined_by,
                'examinedAt' => $this->consultation->examined_at?->toIso8601String(),
            ] : null),
            'fitToWork' => $this->whenLoaded('fitToWork', fn () => $this->fitToWork ? [
                'decision' => $this->fitToWork->decision->value,
                'decisionLabel' => $this->fitToWork->decision->label(),
                'certificateNumber' => $this->fitToWork->certificate_number,
                'followUpPoli' => $this->fitToWork->follow_up_poli,
                'followUpDate' => $this->fitToWork->follow_up_date?->toDateString(),
            ] : null),
        ];
    }
}
