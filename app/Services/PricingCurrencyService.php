<?php

namespace App\Services;

use App\Models\MobileCodes;
use App\Models\Pricing;
use App\Models\User;

class PricingCurrencyService
{
    /**
     * Strip leading/trailing symbols (such as '+') and whitespace from a mobile code.
     */
    public function normalizeMobileCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $normalized = preg_replace('/^[^0-9a-zA-Z]+|[^0-9a-zA-Z]+$/', '', $trimmed);

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * Resolve the currency_id for a user by matching their normalized mobile_code against MobileCodes.
     */
    public function getCurrencyIdForUser(?User $user): ?int
    {
        if (!$user || empty($user->mobile_code)) {
            return null;
        }

        $userCode = $this->normalizeMobileCode((string) $user->mobile_code);
        if ($userCode === null) {
            return null;
        }

        $mobileCodes = MobileCodes::whereNotNull('currency_id')
            ->get(['id', 'code', 'currency_id']);

        foreach ($mobileCodes as $mobileCode) {
            if ($this->normalizeMobileCode((string) $mobileCode->code) === $userCode) {
                return (int) $mobileCode->currency_id;
            }
        }

        return null;
    }

    /**
     * Find the price entry matching a given currency_id from a pricing's price array.
     */
    public function getPriceForCurrency($prices, ?int $currencyId): ?array
    {
        if (!$currencyId || !is_array($prices)) {
            return null;
        }

        foreach ($prices as $entry) {
            if (is_array($entry) && isset($entry['currency_id']) && (int) $entry['currency_id'] === $currencyId) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Format a Pricing model for a user, filtering price to the user's currency_id.
     */
    public function formatPricingForUser(Pricing $pricing, ?int $currencyId): array
    {
        return [
            'id' => $pricing->id,
            'en_title' => $pricing->en_title,
            'ar_title' => $pricing->ar_title,
            'users_count' => (int) $pricing->users_count,
            'price' => $this->getPriceForCurrency($pricing->price, $currencyId),
            'description' => $pricing->description ?? [],
        ];
    }
}
