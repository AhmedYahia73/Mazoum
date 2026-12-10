<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WalletPointService;
use RuntimeException;

class WalletPointController extends Controller
{
    private $walletPointService;

    public function __construct(WalletPointService $walletPointService)
    {
        $this->walletPointService = $walletPointService;
    }

    /**
     * Fetch the authenticated user's wallet and points.
     */
    public function index()
    {
        $user = auth()->user();
        $data = $this->walletPointService->getWalletAndPoints($user);

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    /**
     * Redeem the authenticated user's points into their wallet.
     */
    public function redeem()
    {
        $user = auth()->user();

        try {
            $result = $this->walletPointService->redeemUserPoints($user);

            return response()->json([
                'status'  => true,
                'message' => 'Points redeemed successfully.',
                'data'    => $result,
            ]);
        } catch (RuntimeException $e) {
            $statusCode = in_array($e->getCode(), [400, 404], true) ? $e->getCode() : 400;

            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], $statusCode);
        }
    }
}
