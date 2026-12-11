<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'status',
        'time_zone',
    ];

    public function events()
    {
        return $this->hasMany('App\Models\Events', 'country_id');
    } 
}
