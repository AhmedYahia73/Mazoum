<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RecordCall extends Model
{
    use HasFactory;

    protected $table = 'record_calls';

    protected $fillable = [
        'user_id',
        'call',
    ];

    /**
     * Return full URL for the call recording file.
     */
    public function getCallAttribute($value)
    {
        return $value ? url('storage/' . $value) : null;
    }

    /**
     * User that owns the call recording.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
