<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserChatAttachment extends Model
{
    protected $fillable = [
        'user_chat_id', 'type', 'path', 'original_name', 'mime_type', 'size', 'metadata',
    ];

    protected $casts = [
        'size' => 'integer',
        'metadata' => 'array',
    ];

    public function message()
    {
        return $this->belongsTo(UserChat::class, 'user_chat_id');
    }

    public function getUrlAttribute()
    {
        if (!$this->path) {
            return null;
        }

        return filter_var($this->path, FILTER_VALIDATE_URL)
            ? $this->path
            : url('storage/' . ltrim($this->path, '/'));
    }
}
