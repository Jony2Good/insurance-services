<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $guarded = ['id'];

    public function saga()
    {
        return $this->hasMany(SagaPayment::class, 'payment_id', 'id');
    }
}
