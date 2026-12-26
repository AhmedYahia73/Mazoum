<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PointImage;
use App\Traits\imageTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PointImageController extends Controller
{
    use imageTrait;

    /**
     * List all point images.
     */
    public function index()
    {
        $images = PointImage::orderBy('id', 'asc')->get()->map(function ($item) {
            return [
                'id'         => $item->id,
                'image'      => $item->image,
                'image_url'  => $item->image_url,
                'created_at' => $item->created_at,
                'updated_at' => $item->updated_at,
            ];
        });

        return response()->json([
            'status' => true,
            'images' => $images,
        ], 200);
    }

    /**
     * Show a single point image.
     */
    public function show($id)
    {
        $pointImage = PointImage::find($id);

        if (!$pointImage) {
            return response()->json([
                'status'  => false,
                'message' => 'Point image not found',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'image'  => [
                'id'         => $pointImage->id,
                'image'      => $pointImage->image,
                'image_url'  => $pointImage->image_url,
                'created_at' => $pointImage->created_at,
                'updated_at' => $pointImage->updated_at,
            ],
        ], 200);
    }

    /**
     * Store a new point image.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $path = $this->upload($request, 'image', 'point_images');

        $pointImage = PointImage::create([
            'image' => $path,
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'You add data success',
            'image'   => [
                'id'         => $pointImage->id,
                'image'      => $pointImage->image,
                'image_url'  => $pointImage->image_url,
                'created_at' => $pointImage->created_at,
                'updated_at' => $pointImage->updated_at,
            ],
        ], 201);
    }

    /**
     * Update an existing point image.
     */
    public function update(Request $request, $id)
    {
        $pointImage = PointImage::find($id);

        if (!$pointImage) {
            return response()->json([
                'status'  => false,
                'message' => 'Point image not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $path = $this->update_image($request, $pointImage->image, 'image', 'point_images');

        $pointImage->update([
            'image' => $path,
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'You update data success',
            'image'   => [
                'id'         => $pointImage->id,
                'image'      => $pointImage->image,
                'image_url'  => $pointImage->image_url,
                'created_at' => $pointImage->created_at,
                'updated_at' => $pointImage->updated_at,
            ],
        ], 200);
    }

    /**
     * Delete a point image from storage and database.
     */
    public function destroy($id)
    {
        $pointImage = PointImage::find($id);

        if (!$pointImage) {
            return response()->json([
                'status'  => false,
                'message' => 'Point image not found',
            ], 404);
        }

        $this->deleteImage($pointImage->image);
        $pointImage->delete();

        return response()->json([
            'status'  => true,
            'message' => 'You delete data success',
        ], 200);
    }
}
