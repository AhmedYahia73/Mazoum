<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Services\WalletChargeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class WalletChargeController extends Controller
{
    private $walletChargeService;

    public function __construct(WalletChargeService $walletChargeService)
    {
        $this->walletChargeService = $walletChargeService;
    }

    /**
     * List active payment methods (id and name) for wallet charging.
     */
    public function paymentMethods()
    {
        $paymentMethods = PaymentMethod::where('status', 1)
            ->select('id', 'name')
            ->get();

        return response()->json([
            'payment_methods' => $paymentMethods,
        ]);
    }

    /**
     * Create a new wallet charge request for the authenticated user.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_method_id' => 'required|exists:payment_methods,id',
            'amount' => 'required|numeric|gt:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        try {
            $charge = $this->walletChargeService->createChargeRequest(
                $request->user(),
                (int) $request->payment_method_id,
                (float) $request->amount
            );

            return response()->json([
                'success' => 'Wallet charge request submitted successfully',
                'wallet_charge' => $this->walletChargeService->formatCharge($charge->load(['user', 'payment_method', 'currency'])),
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'errors' => $e->getMessage(),
            ], $e->getCode() ?: 400);
        }
    }

    /**
     * Fetch the authenticated user's pending wallet charge requests.
     */
    public function pending(Request $request)
    {
        $pendingCharges = $this->walletChargeService->getChargesByStatus(
            ['pending'],
            $request->user()->id
        );

        return response()->json([
            'pending_wallet_charges' => $pendingCharges,
        ]);
    }

    /**
     * Fetch the authenticated user's approved and rejected wallet charge requests.
     */
    public function history(Request $request)
    {
        $historyCharges = $this->walletChargeService->getChargesByStatus(
            ['approve', 'reject'],
            $request->user()->id
        );

        return response()->json([
            'history_wallet_charges' => $historyCharges,
        ]);
    }
}
