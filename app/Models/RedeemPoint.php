<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RedeemPoint extends Model
{
    protected $table = 'redeem_points';

    protected $fillable = [
        'point',
        'wallet',
    ];

    protected $casts = [
        'point'  => 'integer',
        'wallet' => 'array',
    ];
}
