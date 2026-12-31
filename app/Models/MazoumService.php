<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MazoumService extends Model
{
    use HasFactory;

    protected $table = 'mazoum_services';

    protected $fillable = [
        'logo',
        'whats',
        'instagram',
        'description',
        'previous_works',
        'email',
        'password',
        'show_data',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'previous_works' => 'array',
        'show_data'      => 'boolean',
    ];

    protected $appends = [
        'logo_url',
    ];

    /**
     * Return full public URL for the service logo.
     */
    public function getLogoUrlAttribute(): ?string
    {
        return isset($this->attributes['logo']) && $this->attributes['logo']
            ? url('storage/' . $this->attributes['logo'])
            : null;
    }
}
