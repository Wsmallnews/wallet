<?php

namespace Wsmallnews\Wallet\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;
use Wsmallnews\Wallet\Support\Utils;

/** One balance: a single owner holding a single wallet type inside a single tenant. */
class Wallet extends SupportModel
{
    protected $table = 'sn_wallets';

    protected $casts = [
        'balance' => 'integer',
        'frozen' => 'integer',
    ];

    protected static function booted(): void
    {
        // Uniqueness goes through a derived key: team_id is nullable, and NULLs never collide in a unique index.
        static::saving(function (self $wallet): void {
            $wallet->dedupe_key = static::dedupeKeyFor($wallet->team_id, $wallet->owner_type, $wallet->owner_id, $wallet->wallet_type_id);
        });
    }

    /** Identity of a wallet: tenant + owner + wallet type, with the tenant-less wallet keyed as 0. */
    public static function dedupeKeyFor(mixed $teamId, mixed $ownerType, mixed $ownerId, mixed $walletTypeId): string
    {
        return hash('sha256', implode('|', [$teamId ?? 0, $ownerType ?? '', $ownerId ?? 0, $walletTypeId ?? 0]));
    }

    /**
     * Wallet owner (Member, User, StoreMember, ...): whatever identity the caller resolved.
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Wallet type.
     */
    public function walletType(): BelongsTo
    {
        return $this->belongsTo(Utils::getWalletTypeModel(), 'wallet_type_id');
    }

    /**
     * Immutable ledger of this wallet.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Utils::getWalletTransactionModel())->orderBy('id', 'asc');
    }

    /**
     * Tenant (NULL = platform, no tenant).
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }

    /**
     * Available balance display.
     */
    public function formatBalance(): string
    {
        return $this->walletType?->format((int) $this->balance) ?? (string) $this->balance;
    }

    /**
     * Frozen amount display.
     */
    public function formatFrozen(): string
    {
        return $this->walletType?->format((int) $this->frozen) ?? (string) $this->frozen;
    }
}
