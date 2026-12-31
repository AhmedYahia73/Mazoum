<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Portfolio extends Model
{
    use HasFactory;

    protected $table = 'portfolios';

    protected $fillable = [
        'name',
        'logo',
        'link',
    ];

    protected $appends = [
        'logo_url',
    ];

    /**
     * Return full public URL for the portfolio logo.
     */
    public function getLogoUrlAttribute(): ?string
    {
        return isset($this->attributes['logo']) && $this->attributes['logo']
            ? url('storage/' . $this->attributes['logo'])
            : null;
    }
}
