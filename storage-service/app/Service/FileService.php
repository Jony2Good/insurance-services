<?php

namespace App\Service;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use App\Models\PolicyDocument;

class FileService
{
    public static function saveFile(array $data)
    {

        \Log::info("Ответ из policy-service", [$data]);
        $vehicleTypes = [
            1 => 'Легковой автомобиль',
            2 => 'Грузовой автомобиль',
            3 => 'Мотоцикл',
        ];

        $brands = [
            1 => 'Toyota',
            2 => 'KAMAZ',
            3 => 'YAMAHA',
        ];

        $models = [
            1 => 'Corolla',
            2 => 'RAV4',
            3 => '21014',
            4 => '21014',
            5 => 'КАМАЗ-65224',
            6 => 'KAMAZ-5490',
            7 => 'Yamaha NEOs',
            9 => 'Yamaha NMAX 125'
        ];

        $colors = [
            1 => 'бирюзовый',
            2 => 'Черный',
            3 => 'белый',
        ];

        $ptsTypes = [
            1 => 'Паспорт транспортного средства',
            2 => 'Электронный паспорт транспортного средства',
        ];

        $policy = $data['policy'] ?? [];

        $vehicle = $policy['vehicle'] ?? [];

        $prepared = [
            'policy_number' => $policy['number'] ?? '',
            'contract_type' => $policy['condition']['contractType'] ?? '',
            'start_date'    => $policy['condition']['startDate'] ?? '',
            'end_date'      => $policy['condition']['endDate'] ?? '',

            'doc_series'    => $policy['docs']['serie'] ?? '',
            'doc_number'    => $policy['docs']['number'] ?? '',
            'doc_issued_by' => $policy['docs']['issued_by'] ?? '',

            'license_series' => $policy['license']['serie'] ?? '',
            'license_number' => $policy['license']['number'] ?? '',

            'vehicle_type'  => $vehicleTypes[$vehicle['vehicleType'] ?? null] ?? '',
            'brand'         => $brands[$vehicle['brand'] ?? null] ?? '',
            'model'         => $models[$vehicle['model'] ?? null] ?? '',
            'vin'           => $vehicle['vin'] ?? '',
            'color'         => $colors[$vehicle['color'] ?? null] ?? '',
            'pts_type'      => $ptsTypes[$vehicle['ptsType'] ?? null] ?? '',
            'pts_series'    => $vehicle['ptsSeries'] ?? '',
            'pts_number'    => $vehicle['ptsNumber'] ?? '',
            'vehicle_year'  => $vehicle['vehicleYear'] ?? '',
            'price'         => $policy['price'] ?? '',
        ];

        $filePath = "policies/{$prepared['policy_number']}.pdf";

        $pdf = Pdf::loadView('policy', $prepared);

        PolicyDocument::updateOrCreate([
            'user_id' =>  $policy['user_id'],
            'number' => $policy['number']
        ], ['path' => $filePath]);

        Storage::put($filePath, $pdf->output());
    }
}
