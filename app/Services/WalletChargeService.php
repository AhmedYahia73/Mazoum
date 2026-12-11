<?php

namespace App\Services;

use App\Models\User;
use App\Models\WalletCharge;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WalletChargeService
{
    private $walletPointService;

    public function __construct(WalletPointService $walletPointService)
    {
        $this->walletPointService = $walletPointService;
    }

    /**
     * Format a WalletCharge record for API responses.
     */
    public function formatCharge(WalletCharge $charge): array
    {
        return [
            'id' => $charge->id,
            'user_id' => $charge->user_id,
            'user_name' => $charge->user?->name,
            'user_mobile' => $charge->user?->mobile,
            'user_mobile_code' => $charge->user?->mobile_code,
            'payment_method_id' => $charge->payment_method_id,
            'payment_method_name' => $charge->payment_method?->name,
            'currency_id' => $charge->currency_id,
            'currency_name' => $charge->currency?->en_name,
            'currency_ar_name' => $charge->currency?->ar_name,
            'amount' => (float) $charge->amount,
            'status' => $charge->status,
            'reject_reason' => $charge->reject_reason,
            'created_at' => $charge->created_at,
        ];
    }

    /**
     * Fetch wallet charge requests filtered by statuses and optional user ID.
     */
    public function getChargesByStatus(array $statuses, ?int $userId = null, int $perPage = 15)
    {
        return WalletCharge::with(['user', 'payment_method', 'currency'])
            ->whereIn('status', $statuses)
            ->when($userId !== null, function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->orderByDesc('id')
            ->paginate($perPage)
            ->through(function (WalletCharge $charge) {
                return $this->formatCharge($charge);
            });
    }

    /**
     * Create a new wallet charge request for the authenticated user,
     * resolving currency_id automatically from normalized mobile_code.
     *
     * @throws RuntimeException
     */
    public function createChargeRequest(User $user, int $paymentMethodId, float $amount): WalletCharge
    {
        $mobileCode = $this->walletPointService->resolveUserMobileCode($user);

        if (!$mobileCode || !$mobileCode->currency_id) {
            throw new RuntimeException('User currency could not be resolved from mobile_code.', 400);
        }

        return WalletCharge::create([
            'user_id' => $user->id,
            'payment_method_id' => $paymentMethodId,
            'currency_id' => $mobileCode->currency_id,
            'amount' => round($amount, 2),
            'status' => 'pending',
            'reject_reason' => null,
        ]);
    }

    /**
     * Approve or reject a pending wallet charge request.
     *
     * @throws RuntimeException
     */
    public function changeStatus(int $chargeId, string $status, ?string $rejectReason = null): WalletCharge
    {
        return DB::transaction(function () use ($chargeId, $status, $rejectReason) {
            $charge = WalletCharge::where('id', $chargeId)->lockForUpdate()->firstOrFail();

            if ($charge->status !== 'pending') {
                throw new RuntimeException('This wallet charge request has already been processed.', 400);
            }

            if ($status === 'approve') {
                $user = User::where('id', $charge->user_id)->lockForUpdate()->firstOrFail();
                $user->wallet = round((float) $user->wallet + (float) $charge->amount, 2);
                $user->save();

                $charge->update([
                    'status' => 'approve',
                    'reject_reason' => null,
                ]);
            } else {
                $charge->update([
                    'status' => 'reject',
                    'reject_reason' => $rejectReason,
                ]);
            }

            return $charge->fresh(['user', 'payment_method', 'currency']);
        });
    }

    /**
     * Update a wallet charge record (Admin only).
     * Adjusts user's wallet if the charge is already approved and amount changes.
     */
    public function updateCharge(int $chargeId, array $data): WalletCharge
    {
        return DB::transaction(function () use ($chargeId, $data) {
            $charge = WalletCharge::where('id', $chargeId)->lockForUpdate()->firstOrFail();

            if ($charge->status === 'approve' && isset($data['amount'])) {
                $diff = round((float) $data['amount'] - (float) $charge->amount, 2);
                if ($diff !== 0.0 && $charge->user_id) {
                    $user = User::where('id', $charge->user_id)->lockForUpdate()->firstOrFail();
                    $user->wallet = round((float) $user->wallet + $diff, 2);
                    $user->save();
                }
            }

            $charge->update($data);

            return $charge->fresh(['user', 'payment_method', 'currency']);
        });
    }
}
