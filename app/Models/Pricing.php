<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Pricing extends Model
{
    protected $table = 'pricing';

    public $timestamp = true;

    protected $fillable = [
        'en_title',
        'ar_title',
        'users_count',
        'price',
        'description',
    ];

    protected $casts = [
        'users_count' => 'integer',
        'price' => 'array',
        'description' => 'array',
    ];

}
