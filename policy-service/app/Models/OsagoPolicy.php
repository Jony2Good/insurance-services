<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OsagoPolicy extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'condition' => 'array',
        'docs' => 'array',
        'license' => 'array',
        'vehicle' => 'array',
    ];
}
