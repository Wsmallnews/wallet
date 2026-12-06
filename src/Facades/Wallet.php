<?php

namespace Wsmallnews\Wallet\Facades;

use Illuminate\Support\Facades\Facade;
use Wsmallnews\Wallet\WalletManager;

/**
 * @method static void registers(string $module, array<string, array<string, mixed>> $types)
 * @method static void registerTransactionTypes(array<string, array<string, mixed>> $types)
 * @method static \Wsmallnews\Wallet\Models\WalletType type(string $ref, bool $shouldException = true)
 * @method static \Wsmallnews\Wallet\WalletManager forTenant(?int $teamId)
 * @method static ?int teamId()
 * @method static array{anchor_rate: string, anchor_currency: string}|null declaredRate(\Wsmallnews\Wallet\Models\WalletType $type)
 * @method static array<int, string> declaredRefs()
 * @method static void seedMissingRateRows(?int $teamId = null)
 * @method static bool setRateEnabled(\Wsmallnews\Wallet\Models\WalletType $type, bool $enabled, ?int $teamId = null)
 * @method static bool setRate(\Wsmallnews\Wallet\Models\WalletType $type, string $anchorRate, string $anchorCurrency, ?int $teamId = null)
 * @method static bool restoreDeclaredRate(\Wsmallnews\Wallet\Models\WalletType $type, ?int $teamId = null)
 * @method static array{wallet_amount: int, snapshot: array<string, mixed>} convertToWallet(int $minorAmount, string $fromCurrency, string $ref, string $rounding = 'half_up')
 * @method static ?\Wsmallnews\Wallet\Models\Wallet wallet(\Illuminate\Database\Eloquent\Model $owner, string $ref)
 * @method static int balance(\Illuminate\Database\Eloquent\Model $owner, string $ref)
 * @method static int frozen(\Illuminate\Database\Eloquent\Model $owner, string $ref)
 * @method static \Wsmallnews\Wallet\Models\WalletTransaction credit(\Illuminate\Database\Eloquent\Model $owner, string $ref, int $amount, array $options = [])
 * @method static \Wsmallnews\Wallet\Models\WalletTransaction debit(\Illuminate\Database\Eloquent\Model $owner, string $ref, int $amount, array $options = [])
 * @method static \Wsmallnews\Wallet\Models\WalletTransaction freeze(\Illuminate\Database\Eloquent\Model $owner, string $ref, int $amount, array $options = [])
 * @method static \Wsmallnews\Wallet\Models\WalletTransaction unfreeze(\Illuminate\Database\Eloquent\Model $owner, string $ref, int $amount, array $options = [])
 * @method static \Wsmallnews\Wallet\Models\WalletTransaction debitFrozen(\Illuminate\Database\Eloquent\Model $owner, string $ref, int $amount, array $options = [])
 * @method static array{out: \Wsmallnews\Wallet\Models\WalletTransaction, in: \Wsmallnews\Wallet\Models\WalletTransaction} transfer(\Illuminate\Database\Eloquent\Model $from, \Illuminate\Database\Eloquent\Model $to, string $ref, int $amount, array $options = [])
 * @method static \Wsmallnews\Wallet\Models\Recharge createRecharge(\Illuminate\Database\Eloquent\Model $owner, string $ref, int $walletAmount, ?string $payCurrency = null)
 * @method static array{wallets: int, mismatched: array<int, array<string, int>>} reconcile()
 *
 * @see WalletManager
 */
class Wallet extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return WalletManager::class;
    }
}
