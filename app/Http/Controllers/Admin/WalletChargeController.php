<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WalletCharge;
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
     * Fetch all pending wallet charge requests.
     */
    public function pending()
    {
        $pendingCharges = $this->walletChargeService->getChargesByStatus(['pending']);

        return response()->json([
            'pending_wallet_charges' => $pendingCharges,
        ]);
    }

    /**
     * Fetch all approved and rejected wallet charge requests.
     */
    public function history()
    {
        $historyCharges = $this->walletChargeService->getChargesByStatus(['approve', 'reject']);

        return response()->json([
            'history_wallet_charges' => $historyCharges,
        ]);
    }

    /**
     * Approve or reject a wallet charge request.
     */
    public function changeStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:approve,reject',
            'reject_reason' => 'required_if:status,reject|nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        try {
            $charge = $this->walletChargeService->changeStatus(
                (int) $id,
                $request->status,
                $request->reject_reason
            );

            return response()->json([
                'success' => 'Wallet charge status updated successfully',
                'wallet_charge' => $this->walletChargeService->formatCharge($charge),
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'errors' => $e->getMessage(),
            ], $e->getCode() ?: 400);
        }
    }

    /**
     * Update a wallet charge request (Admin only).
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'payment_method_id' => 'sometimes|exists:payment_methods,id',
            'currency_id' => 'sometimes|exists:currency,id',
            'amount' => 'sometimes|numeric|gt:0',
            'reject_reason' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        $charge = $this->walletChargeService->updateCharge((int) $id, $validator->validated());

        return response()->json([
            'success' => 'Wallet charge updated successfully',
            'wallet_charge' => $this->walletChargeService->formatCharge($charge),
        ]);
    }

    /**
     * Delete a wallet charge request (Admin only).
     */
    public function destroy($id)
    {
        $charge = WalletCharge::findOrFail($id);
        $charge->delete();

        return response()->json([
            'success' => 'Wallet charge deleted successfully',
        ]);
    }
}
