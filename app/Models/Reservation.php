<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reservation extends Model
{
    protected $table = 'reservation';

    public $timestamp = true;

    protected $fillable = [
        'order_id',
        'user_id',
        'event_name',
        'event_date',
        'event_address',
        'events_count',
        'package_price',
        'mobile',
        'gender',
        'status',
        'employee_name',
        'office_name',
        'employee_price',
        'office_rate',
        'country_id',
    ];

    protected $appends = ['country_name'];

    public function order()
    {
        return $this->belongsTo(Orders::class, 'order_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    public function getCountryNameAttribute()
    {
        return optional($this->country)->name;
    }
}
