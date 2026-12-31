<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PortfolioService;

class PortfolioController extends Controller
{
    private PortfolioService $portfolioService;

    public function __construct(PortfolioService $portfolioService)
    {
        $this->portfolioService = $portfolioService;
    }

    /**
     * Return portfolio items with logo URLs without authentication.
     */
    public function index()
    {
        return response()->json([
            'status'     => true,
            'portfolios' => $this->portfolioService->listPublic(),
        ], 200);
    }
}
