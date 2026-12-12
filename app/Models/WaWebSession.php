<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WaWebSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_key',
        'name',
        'phone',
        'status',
        'qr_code',
        'last_connected_at',
        'created_by',
    ];

    protected $casts = [
        'last_connected_at' => 'datetime',
    ];

    public function chats()
    {
        return $this->hasMany(WaWebChat::class, 'wa_web_session_id');
    }

    public function messages()
    {
        return $this->hasMany(WaWebMessage::class, 'wa_web_session_id');
    }
}
