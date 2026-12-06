<?php

namespace Wsmallnews\Wallet\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Wsmallnews\Wallet\Models\Wallet;
use Wsmallnews\Wallet\Support\Utils;
use Wsmallnews\Wallet\WalletManager;

/**
 * Owner-side wallet access (use on Member, User, StoreMember, ...).
 *
 * Writes always go through WalletManager; the tenant of a wallet comes from the execution context.
 */
trait HasWallets
{
    /**
     * Wallets of every type.
     */
    public function wallets(): MorphMany
    {
        return $this->morphMany(Utils::getWalletModel(), 'owner');
    }

    /**
     * Wallet of one type (read-only, never creates the row).
     */
    public function walletOfType(string $ref): ?Wallet
    {
        return app(WalletManager::class)->wallet($this, $ref);
    }

    /**
     * Available balance of one type (a missing wallet reads as 0).
     */
    public function walletBalance(string $ref): int
    {
        return app(WalletManager::class)->balance($this, $ref);
    }

    /**
     * Frozen amount of one type (a missing wallet reads as 0).
     */
    public function walletFrozen(string $ref): int
    {
        return app(WalletManager::class)->frozen($this, $ref);
    }
}
