<?php

namespace Wsmallnews\Wallet\Support;

use Wsmallnews\Wallet\Exceptions\WalletException;

class Utils
{
    /**
     * Read a `sn-wallet` config value (dot notation).
     */
    public static function getConfig(?string $name, mixed $default = null): mixed
    {
        return config("sn-wallet.{$name}", $default);
    }

    /**
     * Configured model class for a wallet table.
     *
     * @param  string  $name  type / rate / wallet / transaction / recharge
     */
    public static function getModel(string $name, bool $shouldException = true): ?string
    {
        $model = static::getConfig("models.{$name}", null);

        if (! $model && $shouldException) {
            throw new WalletException("Wallet model [{$name}] is not configured.");
        }

        return $model;
    }

    public static function getWalletTypeModel(): string
    {
        return static::getModel('wallet_type');
    }

    public static function getWalletRateModel(): string
    {
        return static::getModel('wallet_rate');
    }

    public static function getWalletModel(): string
    {
        return static::getModel('wallet');
    }

    public static function getWalletTransactionModel(): string
    {
        return static::getModel('wallet_transaction');
    }

    public static function getRechargeModel(): string
    {
        return static::getModel('recharge');
    }
}
