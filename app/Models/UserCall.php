<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserCall extends Model
{
    use HasFactory;

    public const STATUS_RINGING   = 'ringing';
    public const STATUS_ACCEPTED  = 'accepted';
    public const STATUS_ENDED     = 'ended';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_MISSED    = 'missed';
    public const STATUS_BUSY      = 'busy';
    public const STATUS_CANCELLED = 'cancelled';

    public const TERMINAL_STATUSES = [
        self::STATUS_ENDED,
        self::STATUS_REJECTED,
        self::STATUS_MISSED,
        self::STATUS_BUSY,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'user_calls';

    protected $fillable = [
        'user_id',
        'caller_type',
        'caller_id',
        'channel_name',
        'call_type',
        'status',
        'started_at',
        'accepted_at',
        'ended_at',
        'expires_at',
        'ended_by_type',
        'ended_by_id',
        'end_reason',
    ];

    protected $casts = [
        'started_at'  => 'datetime',
        'accepted_at' => 'datetime',
        'ended_at'    => 'datetime',
        'expires_at'  => 'datetime',
    ];

    /**
     * Target customer of the call.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Check if the call is in a closed/terminal state.
     */
    public function isClosed(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    /**
     * Check if the call token/session is expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
