<?php

namespace Wsmallnews\Wallet\Services;

use Wsmallnews\Support\Features\Exchange\ExchangeRateService;
use Wsmallnews\Wallet\Exceptions\WalletException;
use Wsmallnews\Wallet\Models\WalletType;

/**
 * Conversion engine between currencies and wallet units (bcmath strings, never floats).
 *
 *   order currency --exchange rate--> anchor currency --anchor rate--> wallet unit
 *
 * The anchor rate reads "1 anchor major unit = anchor_rate wallet major units". The anchor
 * currency is snapshotted on each rate row, so changing the accounting base currency only adds
 * one exchange-rate hop. Refunds never convert again: they settle against the snapshot.
 */
class ConversionService
{
    public function __construct(
        protected RateService $rates,
        protected ExchangeRateService $exchangeRates,
    ) {}

    /**
     * Accounting base currency.
     */
    public function baseCurrency(): string
    {
        return $this->rates->baseCurrency();
    }

    /**
     * Currency amount (minor units) -> wallet amount (minor units).
     *
     * @param  string  $rounding  up (deductions: away from zero, protects the platform) / down (toward zero) / half_up (default)
     * @return array{wallet_amount: int, snapshot: array<string, mixed>}
     */
    public function convert(int $minorAmount, string $fromCurrency, WalletType $type, ?int $teamId = null, string $rounding = 'half_up'): array
    {
        if ($minorAmount < 0) {
            throw new WalletException('Amount cannot be negative.');
        }

        $rate = $this->rates->anchor($type, $teamId);
        $fromCurrency = strtoupper($fromCurrency);
        $anchorCurrency = strtoupper((string) $rate->anchor_currency);

        $exchangeRate = null;
        $anchorMinor = $minorAmount;

        if ($fromCurrency !== $anchorCurrency) {
            $exchangeRate = $this->exchangeRates->rate($fromCurrency, $anchorCurrency);
            $anchorMinor = $this->exchangeRates->convertMinor($minorAmount, $fromCurrency, $anchorCurrency, $exchangeRate, 'half_up');
        }

        $walletAmount = $this->applyAnchor($anchorMinor, $anchorCurrency, (string) $rate->anchor_rate, (int) $type->decimals, $rounding);

        $snapshot = [
            'order_currency' => $fromCurrency,
            'order_amount' => $minorAmount,
            'anchor_currency' => $anchorCurrency,
            'exchange_rate' => $exchangeRate,
            'anchor_rate' => (string) $rate->anchor_rate,
            'wallet_type' => $type->code,
            'wallet_decimals' => (int) $type->decimals,
            'wallet_amount' => $walletAmount,
            'rounding' => $rounding,
        ];

        return ['wallet_amount' => $walletAmount, 'snapshot' => $snapshot];
    }

    /**
     * Wallet amount (minor units) -> currency amount (minor units); prices recharge orders.
     * Unreviewed recharge code; see the Recharge model.
     */
    public function convertToCurrency(int $walletAmount, WalletType $type, string $toCurrency, ?int $teamId = null): int
    {
        if ($walletAmount < 0) {
            throw new WalletException('Amount cannot be negative.');
        }

        $rate = $this->rates->anchor($type, $teamId);
        $anchorCurrency = strtoupper((string) $rate->anchor_currency);
        $toCurrency = strtoupper($toCurrency);

        // Wallet minor units -> anchor major units (÷ precision ÷ anchor rate) -> anchor minor units
        $scale = bcpow('10', (string) max((int) $type->decimals, 0));
        $anchorMajor = bcdiv(bcdiv((string) $walletAmount, $scale, 20), (string) $rate->anchor_rate, 20);
        $anchorMinor = $this->exchangeRates->round(bcmul($anchorMajor, bcpow('10', (string) $this->exchangeRates->minorUnit($anchorCurrency), 20), 20), 'half_up');

        if ($anchorCurrency === $toCurrency) {
            return $anchorMinor;
        }

        return $this->exchangeRates->convertMinor($anchorMinor, $anchorCurrency, $toCurrency, $this->exchangeRates->rate($anchorCurrency, $toCurrency), 'half_up');
    }

    /**
     * Give back the proportional share of a deduction, exactly as snapshotted (never converted again).
     */
    public function reverseBySnapshot(int $refundMinor, array $snapshot): int
    {
        $orderAmount = (int) ($snapshot['order_amount'] ?? 0);
        $walletAmount = (int) ($snapshot['wallet_amount'] ?? 0);

        if ($orderAmount <= 0 || $walletAmount < 0) {
            throw new WalletException('Invalid wallet deduction snapshot.');
        }

        if ($refundMinor <= 0) {
            throw new WalletException('Refund amount must be positive.');
        }

        if ($refundMinor >= $orderAmount) {
            return $walletAmount;
        }

        return $this->exchangeRates->round(bcmul(bcdiv((string) $refundMinor, (string) $orderAmount, 20), (string) $walletAmount, 20), 'half_up');
    }

    /**
     * Anchor conversion: walletMinor = anchorMinor / 10^mu(anchor) × anchorRate × 10^walletDecimals
     */
    protected function applyAnchor(int $anchorMinor, string $anchorCurrency, string $anchorRate, int $walletDecimals, string $rounding): int
    {
        $value = bcdiv((string) $anchorMinor, bcpow('10', (string) $this->exchangeRates->minorUnit($anchorCurrency), 20), 20);
        $value = bcmul($value, $anchorRate, 20);
        $value = bcmul($value, bcpow('10', (string) max($walletDecimals, 0), 20), 20);

        return $this->exchangeRates->round($value, $rounding);
    }
}
