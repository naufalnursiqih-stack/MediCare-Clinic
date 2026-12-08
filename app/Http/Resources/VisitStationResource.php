<?php

namespace App\Http\Resources;

use App\Models\VisitStation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VisitStation
 */
class VisitStationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            ...$this->station->toArray(),
            'sequence' => $this->sequence,
            'status' => $this->status->value,
            'result' => $this->result,
            'flag' => $this->flag?->value,
            'recordedBy' => $this->recorded_by,
            'performedBy' => $this->performed_by,
            'startedAt' => $this->started_at?->toIso8601String(),
            'finishedAt' => $this->finished_at?->toIso8601String(),
        ];
    }
}
