<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PointSetting extends Model
{
    protected $table = 'point_settings';

    protected $fillable = [
        'make_account',
        'new_user',
    ];

    protected $casts = [
        'make_account' => 'integer',
        'new_user'     => 'integer',
    ];
}
