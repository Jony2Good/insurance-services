<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'passport_serie' => $this->passport_serie,
            'passport_number' => $this->passport_number,
            'passport_issued_by' => $this->passport_issued_by,
            'passport_issue_date' => $this->passport_issue_date,
            'passport_registration_address' => $this->passport_registration_address,
        ];
    }
}
