<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;

class EventUsers extends Model
{
    use SoftDeletes;

    protected $table = 'event_users';

    public $timestamp = true;

    protected $fillable = [
        'event_id', 'uu_id', 'message_id', 'name', 'mobile', 'status', 'scan', 'scan_at', 'get_location', 'users_count',
        'is_sent', 'is_delivered', 'qr_sent', 'is_accepted', 'is_refused' , 'log' , 'sent_from' , 'is_read',
        'error_title', 'error','confirmed_at','is_open','is_new_sent','scan_count',
        'is_send_congratulation','code', "send_type", "accept_count", "remember", "remeber_at", "reminder_template",
        "send_time", "accept_time", "user_id", "phone_number", "new_seeting_id", "suit_num"
    ];

    public function new_setting()
    {
        return $this->belongsTo('App\Models\NewSetting', 'new_seeting_id');
    }

    public function enter()
    {
        return $this->hasMany('App\Models\EnterUserEvent', 'event_user_id');
    }

    public function msgs(){
        return $this->hasMany(EventChat::class, "event_user_id");
    }

    public function best_memories(){
        return $this->hasMany(Memory::class, "event_user_id");
    }

    public function un_read_user_msgs(){
        return $this->hasMany(EventChat::class, "event_user_id")
        ->where("is_read", false)
        ->where("user_sent", 1);
    }

    public function un_read_vistor_msgs(){
        return $this->hasMany(EventChat::class, "event_user_id")
        ->where("is_read", false)
        ->where("user_sent", 0);
    }

    protected $casts = [
        'scan_at' => 'array',
    ];

    public function congratulation_msg(){
        return $this->hasMany(CongratulationMessages::class, "event_user_id");
    }

    public function event_action(){
        return $this->hasMany(EventUserActions::class, "event_user_id")
        ->where('action','accept_event');
    }

    public function setScanAtAttribute($value)
    {
        // لو القيمة فاضية، خليه يحتفظ بالقيمة القديمة كما هي
        if (empty($value)) {
            return;
        }

        $status = $this->scan_at ? json_decode($this->attributes['scan_at'], true) : [];

        $status[] = $value;

        $this->attributes['scan_at'] = json_encode($status);
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        // Generate unique code when creating a new EventUsers record
        static::creating(function ($model) {
            if (empty($model->code)) {
                $model->code = self::generateUniqueCode();
            }
        });
    }

    /**
     * Generate a unique code for EventUsers.
     *
     * @return string
     */
    public static function generateUniqueCode()
    {
        do {
            // Generate a random 6-character alphanumeric code
            $code = strtolower(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 6));
        } while (self::where('code', $code)->exists());

        return $code;
    }

    public function event()
    {
        return $this->belongsTo('App\Models\Events', 'event_id');
    }

    public function qr_image()
    {
        return $this->hasOne(Qr_Code::class, 'event_user_id')->latest();
    }

    // public function mobile_code()
    // {
    //     return $this->belongsTo('App\Models\MobileCodes', 'code_id');
    // }
}
