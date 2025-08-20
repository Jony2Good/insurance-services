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
            'dl_serie' => $this->dl_serie,
            'dl_number' => $this->dl_number,
            'dl_issued_by' => $this->dl_issued_by,
            'dl_issue_date' => $this->dl_issue_date,
            'dl_category' => $this->dl_category,
        ];
    }
}
