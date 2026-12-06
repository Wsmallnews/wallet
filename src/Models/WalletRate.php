<?php

namespace Wsmallnews\Wallet\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;
use Wsmallnews\Wallet\Exceptions\WalletException;
use Wsmallnews\Wallet\Support\Utils;

/**
 * Anchor rate of one wallet type for one tenant. Exactly one row per (type, tenant); the tenant-less
 * row is the platform's own and no tenant reads it.
 */
class WalletRate extends SupportModel
{
    protected $table = 'sn_wallet_rates';

    protected $casts = [
        'enabled' => 'boolean',
    ];

    protected static function booted(): void
    {
        // The key is derived on every save: team_id is nullable, so a unique index on it would not dedupe.
        static::saving(function (self $rate): void {
            $rate->dedupe_key = static::dedupeKeyFor($rate->wallet_type_id, $rate->team_id);

            if (! is_numeric((string) $rate->anchor_rate) || bccomp((string) $rate->anchor_rate, '0', 8) <= 0) {
                throw new WalletException('Anchor rate must be greater than zero.');
            }
        });

        // A row is a single editable record, never deleted: put the declared rate back instead.
        static::deleting(function () {
            throw new WalletException('Wallet rate rows cannot be deleted; restore the declared rate instead.');
        });
    }

    /** Identity of a rate row: wallet type + tenant, with the tenant-less row keyed as 0. */
    public static function dedupeKeyFor(mixed $walletTypeId, mixed $teamId): string
    {
        return hash('sha256', implode('|', [$walletTypeId ?? 0, $teamId ?? 0]));
    }

    /**
     * Anchor rate display, e.g. `100 POINT / 1 CNY`.
     */
    public function formatAnchor(): string
    {
        return trim("{$this->anchor_rate} " . $this->walletType?->currency_code . ' / 1 ' . $this->anchor_currency);
    }

    /**
     * Whether this row is the platform's own.
     */
    public function isDefault(): bool
    {
        return is_null($this->team_id);
    }

    /**
     * Whether the row no longer matches the rate the owning module declared.
     *
     * @param  array{anchor_rate: string, anchor_currency: string}  $declared
     */
    public function differsFrom(array $declared): bool
    {
        return strtoupper((string) $this->anchor_currency) !== strtoupper((string) ($declared['anchor_currency'] ?? ''))
            || bccomp((string) $this->anchor_rate, (string) ($declared['anchor_rate'] ?? '0'), 8) !== 0;
    }

    /**
     * Wallet type this rate belongs to.
     */
    public function walletType(): BelongsTo
    {
        return $this->belongsTo(Utils::getWalletTypeModel());
    }

    /**
     * Tenant (NULL = the platform's own row).
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }
}
