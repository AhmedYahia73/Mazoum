<?php

namespace App\Services;

use App\Models\MobileCodes;
use App\Models\RedeemPoint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WalletPointService
{
    /**
     * Strip symbols (e.g. +, -, spaces) from a mobile code for normalized comparison.
     */
    public function normalizeCode(?string $code): string
    {
        return preg_replace('/[^a-zA-Z0-9]/', '', (string) $code);
    }

    /**
     * Resolve the user's MobileCodes record and currency_id by matching normalized mobile_code.
     */
    public function resolveUserMobileCode(User $user): ?MobileCodes
    {
        $normalizedUserCode = $this->normalizeCode($user->mobile_code);

        if ($normalizedUserCode === '') {
            return null;
        }

        return MobileCodes::with('currency')
            ->get()
            ->first(function (MobileCodes $mobileCode) use ($normalizedUserCode) {
                return $this->normalizeCode($mobileCode->code) === $normalizedUserCode;
            });
    }

    /**
     * Find the wallet conversion entry matching the given currency_id in RedeemPoint.
     */
    public function findWalletEntryForCurrency(RedeemPoint $redeemPoint, int $currencyId): ?array
    {
        $wallets = is_array($redeemPoint->wallet) ? $redeemPoint->wallet : [];

        foreach ($wallets as $entry) {
            if (isset($entry['currency_id']) && (int) $entry['currency_id'] === $currencyId) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Fetch the user's wallet, points, currency, and current redeem rate.
     */
    public function getWalletAndPoints(User $user): array
    {
        $mobileCode = $this->resolveUserMobileCode($user);
        $currency = $mobileCode ? $mobileCode->currency : null;
        $currencyId = $mobileCode ? $mobileCode->currency_id : null;

        $redeemRate = null;
        if ($currencyId !== null) {
            $redeemPoint = RedeemPoint::first();
            if ($redeemPoint && $redeemPoint->point > 0) {
                $entry = $this->findWalletEntryForCurrency($redeemPoint, (int) $currencyId);
                if ($entry !== null) {
                    $units = intdiv((int) $user->points, (int) $redeemPoint->point);
                    $mony = (float) ($entry['mony'] ?? 0);
                    $redeemRate = [
                        'point'             => (int) $redeemPoint->point,
                        'mony'              => $mony,
                        'currency_id'       => (int) $currencyId,
                        'redeemable_units'  => $units,
                        'redeemable_wallet' => round($units * $mony, 2),
                    ];
                }
            }
        }

        return [
            'wallet'      => (float) $user->wallet,
            'points'      => (int) $user->points,
            'currency_id' => $currencyId ? (int) $currencyId : null,
            'currency'    => $currency ? [
                'id'      => $currency->id,
                'en_name' => $currency->en_name,
                'ar_name' => $currency->ar_name,
            ] : null,
            'redeem_rate' => $redeemRate,
        ];
    }

    /**
     * Redeem all whole point units for the user into their wallet using their currency rate.
     *
     * @throws RuntimeException
     */
    public function redeemUserPoints(User $user): array
    {
        $mobileCode = $this->resolveUserMobileCode($user);
        if (!$mobileCode || !$mobileCode->currency_id) {
            throw new RuntimeException('User currency could not be resolved from mobile_code.', 404);
        }

        $currencyId = (int) $mobileCode->currency_id;
        $redeemPoint = RedeemPoint::first();

        if (!$redeemPoint || (int) $redeemPoint->point <= 0) {
            throw new RuntimeException('Redeem points configuration is not available.', 404);
        }

        $entry = $this->findWalletEntryForCurrency($redeemPoint, $currencyId);
        if ($entry === null || !isset($entry['mony'])) {
            throw new RuntimeException('No redeem rate configured for user currency.', 404);
        }

        $pointsPerUnit = (int) $redeemPoint->point;
        $monyPerUnit = (float) $entry['mony'];

        return DB::transaction(function () use ($user, $currencyId, $pointsPerUnit, $monyPerUnit) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            $currentPoints = (int) $lockedUser->points;
            $units = intdiv($currentPoints, $pointsPerUnit);

            if ($units <= 0) {
                throw new RuntimeException('Insufficient points to redeem.', 400);
            }

            $addedWallet = round($units * $monyPerUnit, 2);
            $deductedPoints = $units * $pointsPerUnit;

            $lockedUser->wallet = round((float) $lockedUser->wallet + $addedWallet, 2);
            $lockedUser->points = $currentPoints - $deductedPoints;
            $lockedUser->save();

            return [
                'wallet'          => (float) $lockedUser->wallet,
                'points'          => (int) $lockedUser->points,
                'currency_id'     => $currencyId,
                'units'           => $units,
                'added_wallet'    => $addedWallet,
                'deducted_points' => $deductedPoints,
            ];
        });
    }
}
