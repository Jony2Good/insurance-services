<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverLicenseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'serie' => $this->serie,
            'number' => $this->number,
            'issued_by' => $this->issued_by,
            'issue_date' => $this->issue_date,
            'category' => $this->category,
        ];
    }
}
