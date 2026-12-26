<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PointImage extends Model
{
    use HasFactory;

    protected $table = 'point_images';

    protected $fillable = [
        'image',
    ];

    protected $appends = [
        'image_url',
    ];

    /**
     * Return full public URL for the point image.
     */
    public function getImageUrlAttribute()
    {
        return isset($this->attributes['image']) && $this->attributes['image']
            ? url('storage/' . $this->attributes['image'])
            : null;
    }
}
