<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePrice extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'service_id',
        'size',
        'long_hair',
        'price',
    ];

    protected $casts = [
        'long_hair' => 'boolean',
        'price' => 'float',
    ];
}
