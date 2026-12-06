<?php

namespace Wsmallnews\Wallet\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Wallet\Support\Utils;
use Wsmallnews\Wallet\WalletManager;

/** One wallet unit a module offers (balance, points, ...), declared by that module's code. */
class WalletType extends SupportModel
{
    protected $table = 'sn_wallet_types';

    protected $casts = [
        'decimals' => 'integer',
        'enabled' => 'boolean',
    ];

    /**
     * The rate row of one tenant, or of the platform when there is no tenant. There is no fallback:
     * a tenant never reads the platform's default row. A disabled row is still returned: it is the
     * tenant-level switch.
     */
    public function effectiveRate(?int $teamId = null): ?WalletRate
    {
        return $this->rates()->where('team_id', $teamId)->first();
    }

    /**
     * Whether new earning and spending are allowed for a tenant: the module's global switch and the
     * switch on that tenant's own rate row must both be on. No row means not usable: a tenant never
     * reads another tenant's row, and a stored type that no module declares any more never gets one.
     */
    public function isUsable(?int $teamId): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $rate = $this->effectiveRate($teamId);

        return $rate !== null && $rate->enabled;
    }

    /**
     * Wallet minor units as a major-unit decimal string (bcmath, never floats).
     */
    public function toMajor(int $minorAmount): string
    {
        $scale = max((int) $this->decimals, 0);

        return bcdiv((string) $minorAmount, bcpow('10', (string) $scale), $scale);
    }

    /**
     * Display string: major unit plus the unit code.
     */
    public function format(int $minorAmount): string
    {
        return $this->toMajor($minorAmount) . ' ' . $this->currency_code;
    }

    /**
     * Resolve a type by its `{module}.{code}` reference.
     */
    public static function getType(string $ref, bool $shouldException = true): ?WalletType
    {
        return app(WalletManager::class)->type($ref, $shouldException);
    }

    /** Reference used by module code and stored on documents: `{module}.{code}`. */
    protected function ref(): Attribute
    {
        return Attribute::get(fn (): string => "{$this->module}.{$this->code}");
    }

    /**
     * Wallets of this type.
     */
    public function wallets(): HasMany
    {
        return $this->hasMany(Utils::getWalletModel());
    }

    /**
     * Anchor rates: the platform's row (team_id NULL) plus one row per tenant, each read on its own.
     */
    public function rates(): HasMany
    {
        return $this->hasMany(Utils::getWalletRateModel());
    }
}
