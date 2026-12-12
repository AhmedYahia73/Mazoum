<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WaWebChat extends Model
{
    use HasFactory;

    protected $fillable = [
        'wa_web_session_id',
        'jid',
        'phone',
        'name',
        'unread_count',
        'last_message',
        'last_message_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(WaWebSession::class, 'wa_web_session_id');
    }

    public function messages()
    {
        return $this->hasMany(WaWebMessage::class, 'wa_web_chat_id');
    }
}
