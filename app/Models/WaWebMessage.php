<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WaWebMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'wa_web_session_id',
        'wa_web_chat_id',
        'message_id',
        'jid',
        'from_me',
        'sender_phone',
        'message_type',
        'body',
        'media_url',
        'status',
        'message_timestamp',
        'raw_payload',
    ];

    protected $casts = [
        'from_me' => 'boolean',
        'message_timestamp' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(WaWebSession::class, 'wa_web_session_id');
    }

    public function chat()
    {
        return $this->belongsTo(WaWebChat::class, 'wa_web_chat_id');
    }
}
