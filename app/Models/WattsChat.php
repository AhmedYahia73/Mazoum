<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WattsChat extends Model
{
    use HasFactory;

    protected $fillable = [
        'phone',
        'name',
        'message',
        'message_id',
        'is_sent_by_me',
        'status',
        'message_type',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
        'error_code',
        'error_message',
        'meta_payload',
        "template_name",
        "from",
        "event_user_id",
        "event_id",
        "phone_numer_id",
    ];

    protected $casts = [
        'is_sent_by_me' => 'boolean',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'failed_at' => 'datetime',
    ];
}
