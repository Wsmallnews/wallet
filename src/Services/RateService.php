<?php

namespace Wsmallnews\Wallet\Services;

use Wsmallnews\Wallet\Exceptions\WalletException;
use Wsmallnews\Wallet\Models\WalletRate;
use Wsmallnews\Wallet\Models\WalletType;
use Wsmallnews\Wallet\Support\Utils;

/**
 * Anchor rate resolution: how many wallet units one anchor-currency unit is worth, per tenant.
 *
 * It is the second hop of the conversion; the first hop between currencies is the support
 * package's exchange-rate service.
 */
class RateService
{
    /**
     * Default currency a wallet unit is anchored to (also the fallback recharge currency).
     * Null in the config means the site's default currency.
     */
    public function baseCurrency(): string
    {
        $configured = (string) Utils::getConfig('base_currency', '');

        return strtoupper($configured ?: sn_money()->defaultCurrency());
    }

    /**
     * Anchor rate in effect for a tenant (that tenant's own row; the platform's when there is no tenant).
     */
    public function anchor(WalletType $type, ?int $teamId = null): WalletRate
    {
        $rate = $type->effectiveRate($teamId);

        if (! $rate) {
            throw new WalletException("Wallet type [{$type->ref}] has no available anchor rate.");
        }

        if (! $rate->enabled) {
            throw new WalletException("Wallet type [{$type->ref}] is switched off for this tenant.");
        }

        return $rate;
    }
}
