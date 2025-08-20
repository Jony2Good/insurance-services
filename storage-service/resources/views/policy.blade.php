<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Электронный полис ОСАГО</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
        }

        .block {
            margin-bottom: 10px;
        }

        .title {
            font-weight: bold;
        }
    </style>
</head>
<body>
    <h2>Электронный полис ОСАГО</h2>
    <div class="block">
        <span class="title">Номер полиса:</span> {{ $policy_number }}
    </div>
    <div class="block">
        <span class="title">Срок действия:</span> {{ $start_date }} - {{ $end_date }}
    </div>
    <div class="block">
        <span class="title">Стоимость:</span> {{ $price }} ₽
    </div>

    <h3>Документы страхователя</h3>
    <div class="block">
        <span class="title">Паспорт:</span> серия {{ $doc_series }} № {{ $doc_number }}, выдан {{ $doc_issued_by }}
    </div>
    <div class="block">
        <span class="title">Вод. удостоверение:</span> серия {{ $license_series }} № {{ $license_number }}
    </div>

    <h3>Транспортное средство</h3>
    <div class="block">
        <span class="title">Тип ТС:</span> {{ $vehicle_type }}
    </div>
    <div class="block">
        <span class="title">Марка и модель:</span> {{ $brand }} {{ $model }}
    </div>
    <div class="block">
        <span class="title">VIN:</span> {{ $vin }}
    </div>
    <div class="block">
        <span class="title">Год выпуска:</span> {{ $vehicle_year }}
    </div>
    <div class="block">
        <span class="title">Цвет:</span> {{ $color }}
    </div>
    <div class="block">
        <span class="title">{{ $pts_type }}:</span> серия {{ $pts_series }} № {{ $pts_number }}
    </div>
</body>

</html>
