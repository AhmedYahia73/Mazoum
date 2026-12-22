<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Orders extends Model
{
    protected $table = 'orders';

    public $timestamp = true;

    protected $fillable = [
        'order_number', 'user_id', 'type', 'offer_id', 'total',
        'operation_date' , 'users_count' , 'currency_id',
        'start_subscription_date' , 'duration_type' , 'duration',
        'payment_type','employee_gender','is_paid', 'payment_method',
        'payment_type', 'payment_description'
    ];

    public function user()
    {
        return $this->belongsTo('App\Models\User','user_id');
    }

    public function offer()
    {
        return $this->belongsTo('App\Models\Packages','offer_id');
    }

    public function currency() {
        return $this->belongsTo('App\Models\Currency','currency_id');
    }

    protected static function boot()
    {
        parent::boot();

        static::created(function ($order) {
            if ($order->is_paid === 'paid') {
                $order->awardOfferPoints();
            }
        });

        static::updated(function ($order) {
            if (
                $order->wasChanged('is_paid') &&
                $order->is_paid === 'paid' &&
                $order->getOriginal('is_paid') !== 'paid'
            ) {
                $order->awardOfferPoints();
            }
        });
    }

    public function awardOfferPoints(): void
    {
        if (!$this->user_id || !$this->offer_id) {
            return;
        }

        $package = Packages::find($this->offer_id);
        if (!$package || (int) $package->points <= 0) {
            return;
        }

        User::where('id', $this->user_id)->increment('points', (int) $package->points);
    }
}
