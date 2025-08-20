<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'vehicleType' => $this->vehicleType,
            'brand' => $this->brand,
            'model' => $this->model,
            'vin' => $this->vin,
            'bodyNumber' => $this->bodyNumber,
            'power' => $this->power,
            'color' => $this->color,
            'ptsType' => $this->ptsType,
            'ptsSeries' => $this->ptsSeries,
            'ptsNumber' => $this->ptsNumber,
            'ptsIssueDate' => $this->ptsIssueDate,
            'vehicleYear' => $this->vehicleYear,
            'regSeries' => $this->regSeries,
            'regNumber' => $this->regNumber,
            'regIssueDate' => $this->regIssueDate,
            'regCountry' => $this->regCountry,
            'regPlate' => $this->regPlate,
            'usagePurpose' => $this->usagePurpose,
        ];
    }
}
