<?php

namespace Wsmallnews\Wallet\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;
use Wsmallnews\Wallet\Casts\TransactionTypeCast;
use Wsmallnews\Wallet\Exceptions\WalletException;
use Wsmallnews\Wallet\Support\Utils;

/** Immutable ledger entry; balances are only a cache of these rows. */
class WalletTransaction extends SupportModel
{
    protected $table = 'sn_wallet_transactions';

    protected $casts = [
        'type' => TransactionTypeCast::class,
        'amount' => 'integer',
        'balance_change' => 'integer',
        'frozen_change' => 'integer',
        'balance_after' => 'integer',
        'frozen_after' => 'integer',
        'options' => 'array',
    ];

    protected static function booted(): void
    {
        // Reversals are new rows with the opposite sign; an entry is never edited or removed.
        static::updating(function () {
            throw new WalletException('Wallet transactions are immutable.');
        });

        static::deleting(function () {
            throw new WalletException('Wallet transactions are immutable.');
        });
    }

    /**
     * Wallet this entry belongs to.
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Utils::getWalletModel());
    }

    /**
     * Business subject (order, recharge, refund, ...).
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Who triggered the entry (the admin behind a manual adjustment).
     */
    public function causer(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Tenant, always the one of the wallet row.
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }
}
