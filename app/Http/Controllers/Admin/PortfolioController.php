<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PortfolioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PortfolioController extends Controller
{
    private PortfolioService $portfolioService;

    public function __construct(PortfolioService $portfolioService)
    {
        $this->portfolioService = $portfolioService;
    }

    /**
     * List all portfolio items.
     */
    public function index()
    {
        return response()->json([
            'status'     => true,
            'portfolios' => $this->portfolioService->listAll(),
        ], 200);
    }

    /**
     * Show a single portfolio item.
     */
    public function show($id)
    {
        $portfolio = $this->portfolioService->findById($id);

        if (!$portfolio) {
            return response()->json([
                'status'  => false,
                'message' => 'Portfolio not found',
            ], 404);
        }

        return response()->json([
            'status'    => true,
            'portfolio' => $this->portfolioService->format($portfolio),
        ], 200);
    }

    /**
     * Store a new portfolio item.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'logo' => 'required|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            'name' => 'nullable|string|max:255',
            'link' => 'nullable|url|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $portfolio = $this->portfolioService->create($request);

        return response()->json([
            'status'    => true,
            'message'   => 'You add data success',
            'portfolio' => $this->portfolioService->format($portfolio),
        ], 201);
    }

    /**
     * Update an existing portfolio item.
     */
    public function update(Request $request, $id)
    {
        $portfolio = $this->portfolioService->findById($id);

        if (!$portfolio) {
            return response()->json([
                'status'  => false,
                'message' => 'Portfolio not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'logo' => 'sometimes|image|mimes:jpeg,png,jpg,gif,webp,svg|max:5120',
            'name' => 'nullable|string|max:255',
            'link' => 'nullable|url|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $updated = $this->portfolioService->update($portfolio, $request);

        return response()->json([
            'status'    => true,
            'message'   => 'You update data success',
            'portfolio' => $this->portfolioService->format($updated),
        ], 200);
    }

    /**
     * Delete a portfolio item from storage and database.
     */
    public function destroy($id)
    {
        $portfolio = $this->portfolioService->findById($id);

        if (!$portfolio) {
            return response()->json([
                'status'  => false,
                'message' => 'Portfolio not found',
            ], 404);
        }

        $this->portfolioService->delete($portfolio);

        return response()->json([
            'status'  => true,
            'message' => 'You delete data success',
        ], 200);
    }
}
