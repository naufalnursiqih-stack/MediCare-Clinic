<?php

namespace Database\Factories;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientVisit>
 */
class PatientVisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => fake()->numberBetween(1, 1000),
            'patient_name' => fake()->name(),
            'source' => PatientVisit::SOURCE_PORTAL,
            'purpose' => fake()->randomElement([VisitPurpose::Mcu, VisitPurpose::General]),
            'status' => VisitStatus::WaitingConsent,
            'visit_date' => today(),
        ];
    }

    public function forPatient(int $patientId): static
    {
        return $this->state(fn () => ['patient_id' => $patientId]);
    }
}
