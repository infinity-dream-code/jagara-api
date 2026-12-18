<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'distance_m' => $this->distance_m,
            'distance_km' => $this->distanceKm(),
            'duration_seconds' => $this->duration_seconds,
            'steps' => $this->steps,
            'calories' => $this->calories,
            'started_at' => optional($this->started_at)?->toIso8601String(),
            'ended_at' => optional($this->ended_at)?->toIso8601String(),
            'share_with_community' => (bool) $this->share_with_community,
            'note' => $this->note,
            'created_at' => optional($this->created_at)?->toIso8601String(),
        ];
    }
}
