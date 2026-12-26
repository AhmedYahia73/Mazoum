<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PointImage;

class PointImageController extends Controller
{
    /**
     * Return point image URLs as a flat array without authentication.
     */
    public function index()
    {
        $images = PointImage::orderBy('id', 'asc')
            ->pluck('image')
            ->map(fn ($path) => url('storage/' . $path))
            ->values()
            ->toArray();

        return response()->json([
            'status' => true,
            'images' => $images,
        ], 200);
    }
}
