<?php

namespace Wsmallnews\Wallet;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Wsmallnews\Support\Exceptions\InvalidSiteException;
use Wsmallnews\Support\Features\Site\SiteContext;
use Wsmallnews\Support\Features\Site\SiteMode;
use Wsmallnews\Support\Support\Utils as SupportUtils;
use Wsmallnews\Wallet\Enums\TransactionType;
use Wsmallnews\Wallet\Exceptions\WalletException;
use Wsmallnews\Wallet\Models\Recharge;
use Wsmallnews\Wallet\Models\Wallet;
use Wsmallnews\Wallet\Models\WalletTransaction;
use Wsmallnews\Wallet\Models\WalletType;
use Wsmallnews\Wallet\Services\ConversionService;
use Wsmallnews\Wallet\Support\TransactionTypes;
use Wsmallnews\Wallet\Support\Utils;

/**
 * Single entry point for every balance change (Wallet facade / app(WalletManager::class)).
 *
 * A type is `{module}.{code}`; a wallet is one tenant x one owner x one type. The tenant comes from the
 * execution context (site mode or panel tenancy), never from the owner's attributes.
 */
class WalletManager
{
    /**
     * Types declared by module code: module => code => params.
     *
     * @var array<string, array<string, array<string, mixed>>>
     */
    protected array $declaredTypes = [];

    protected ?int $teamId = null;

    protected bool $teamIdLocked = false;

    public function __construct(protected ConversionService $conversion) {}

    // ============================== Types ==============================

    /**
     * Declare the wallet types a module offers. Only that module's code consumes them, so the set is
     * fixed here; operators get the switches, never the ability to add types.
     *
     * @param  array<string, array<string, mixed>>  $types  code => name / currency_code / decimals / enabled / anchor_rate / anchor_currency
     */
    public function registers(string $module, array $types): void
    {
        foreach ($types as $code => $params) {
            $params = (array) $params;

            // Checked at declaration time: a type that cannot yield a rate row would otherwise only
            // show up on first use, as a wallet that never works. The check needs the site's base
            // currency (a wallet in that currency may omit anchor_rate), and console/queue boots
            // have no site — there the same check runs on first use instead.
            if (app(SiteContext::class)->site() !== null) {
                $this->declaredRateOf($params, "{$module}.{$code}");
            }

            $this->declaredTypes[$module][(string) $code] = $params;
        }
    }

    /**
     * Register custom transaction types beyond the built-in enum (only when they need their own reporting).
     *
     * @param  array<string, array<string, mixed>>  $types  value => ['label' => ..., 'color' => ...]
     */
    public function registerTransactionTypes(array $types): void
    {
        TransactionTypes::register($types);
    }

    /**
     * Resolve a type by its `{module}.{code}` reference; a declared type is persisted on first use.
     */
    public function type(string $ref, bool $shouldException = true): ?WalletType
    {
        if (! str_contains($ref, '.')) {
            throw new WalletException("Wallet type reference [{$ref}] must be written as `{module}.{code}`.");
        }

        $module = Str::before($ref, '.');
        $code = Str::after($ref, '.');
        $declared = $this->declaredTypes[$module][$code] ?? null;

        $type = $this->findType($module, $code)
            ?? ($declared !== null ? $this->registerType($module, $code, $declared) : null);

        if (! $type) {
            if ($shouldException) {
                throw new WalletException("Wallet type [{$ref}] is not registered.");
            }

            return null;
        }

        // Structure follows the declaration even once the row exists, so a module upgrade reaches stored types.
        if ($declared !== null && ($structure = $this->structureOf($declared)) !== $type->only(array_keys($structure))) {
            $type->forceFill($structure)->save();
        }

        return $type;
    }

    protected function findType(string $module, string $code): ?WalletType
    {
        return Utils::getWalletTypeModel()::query()
            ->where('module', $module)
            ->where('code', $code)
            ->first();
    }

    /**
     * The part of a declaration that code owns for good: the unit and its precision.
     *
     * @return array{currency_code: string, decimals: int}
     */
    protected function structureOf(array $params): array
    {
        return [
            'currency_code' => strtoupper((string) ($params['currency_code'] ?? $this->conversion->baseCurrency())),
            'decimals' => (int) ($params['decimals'] ?? 2),
        ];
    }

    /**
     * Persist a declared type. Name and switches belong to operators afterwards; the declared anchor
     * rate only seeds the platform's default row.
     */
    protected function registerType(string $module, string $code, array $params): WalletType
    {
        return DB::transaction(function () use ($module, $code, $params) {
            try {
                $type = Utils::getWalletTypeModel()::updateOrCreate(
                    ['module' => $module, 'code' => $code],
                    [
                        'name' => (string) ($params['name'] ?? $code),
                        ...$this->structureOf($params),
                        'enabled' => (bool) ($params['enabled'] ?? true),
                    ],
                );
            } catch (QueryException $exception) {
                // A concurrent request persisted the same type first.
                $type = $this->findType($module, $code) ?? throw $exception;
            }

            $this->seedRateRowIfMissing($type, null);

            return $type;
        });
    }

    /**
     * The anchor rate the owning module declared for a type, or null when no module declares it any
     * more (a stored type that is left over): it never gets a rate row, so it is not usable.
     *
     * @return array{anchor_rate: string, anchor_currency: string}|null
     */
    public function declaredRate(WalletType $type): ?array
    {
        $declared = $this->declaredTypes[$type->module][$type->code] ?? null;

        return $declared === null ? null : $this->declaredRateOf($declared, $type->ref);
    }

    /**
     * References (`{module}.{code}`) of every declared type, in declaration order.
     *
     * @return array<int, string>
     */
    public function declaredRefs(): array
    {
        $refs = [];

        foreach ($this->declaredTypes as $module => $codes) {
            foreach (array_keys($codes) as $code) {
                $refs[] = "{$module}.{$code}";
            }
        }

        return $refs;
    }

    /**
     * What a declaration stands for as an anchor rate. A wallet in the base currency may omit
     * `anchor_rate`: one of its units is one base-currency unit. Any other wallet has to state its rate.
     *
     * @return array{anchor_rate: string, anchor_currency: string}
     */
    protected function declaredRateOf(array $declared, string $ref): array
    {
        $unit = strtoupper((string) ($declared['currency_code'] ?? ''));
        $anchorCurrency = isset($declared['anchor_currency']) ? strtoupper((string) $declared['anchor_currency']) : null;

        if (isset($declared['anchor_rate'])) {
            $rate = (string) $declared['anchor_rate'];

            if (! is_numeric($rate) || bccomp($rate, '0', 8) <= 0) {
                throw new WalletException("Wallet type [{$ref}] declares an anchor_rate that is not greater than zero.");
            }

            // A fully declared rate needs no site: queues and callbacks settle with it too.
            return ['anchor_rate' => $rate, 'anchor_currency' => $anchorCurrency ?? $this->conversion->baseCurrency()];
        }

        // Only a wallet in the base currency may omit the rate, so that check reads the site's base.
        $baseCurrency = $this->conversion->baseCurrency();
        $unit = $unit !== '' ? $unit : $baseCurrency;
        $anchorCurrency ??= $baseCurrency;

        // The anchor has to be the base currency too: another anchor with no rate would read as 1:1
        // between two different currencies.
        if ($unit !== $baseCurrency || $anchorCurrency !== $baseCurrency) {
            throw new WalletException("Wallet type [{$ref}] must declare anchor_rate: only a wallet in the base currency [{$baseCurrency}] may omit it.");
        }

        return ['anchor_rate' => '1', 'anchor_currency' => $baseCurrency];
    }

    /**
     * Switch one tenant's use of a type on or off (the platform's when there is no tenant): new
     * earning and spending stop, nothing else. The switch sits on that tenant's own rate row.
     *
     * @return bool false when the module declared no rate, so there is no row to carry a switch
     */
    public function setRateEnabled(WalletType $type, bool $enabled, ?int $teamId = null): bool
    {
        if ($this->declaredRate($type) === null) {
            return false;
        }

        $this->seedRateRowIfMissing($type, $teamId);

        $type->effectiveRate($teamId)?->update(['enabled' => $enabled]);

        return true;
    }

    /**
     * Edit one tenant's rate row (the platform's when there is no tenant); the switch state is left
     * alone. A missing row is seeded from the declaration first.
     *
     * @return bool false when the module declared no rate
     */
    public function setRate(WalletType $type, string $anchorRate, string $anchorCurrency, ?int $teamId = null): bool
    {
        if ($this->declaredRate($type) === null) {
            return false;
        }

        $this->seedRateRowIfMissing($type, $teamId);

        $type->effectiveRate($teamId)?->update([
            'anchor_rate' => $anchorRate,
            'anchor_currency' => strtoupper($anchorCurrency),
        ]);

        return true;
    }

    /**
     * Put the declared anchor rate back on one tenant's row; the switch state is left alone.
     *
     * A later change to the module's declaration never reaches an existing row on its own: the row
     * keeps its rate until someone restores it here.
     *
     * @return bool false when the module declared no rate
     */
    public function restoreDeclaredRate(WalletType $type, ?int $teamId = null): bool
    {
        if (($declared = $this->declaredRate($type)) === null) {
            return false;
        }

        return $this->setRate($type, $declared['anchor_rate'], $declared['anchor_currency'], $teamId);
    }

    /**
     * Rate rows are isolated per tenant: the platform's default row serves the platform's own wallets
     * and a tenant never reads it. The first use of a type under a tenant seeds that tenant's own row
     * from the module declaration, so a tenant starts from the declared rate without touching the
     * platform. Rows are never deleted, only edited; a row that is missing (removed in the database
     * directly) is seeded again the same way.
     */
    protected function seedRateRowIfMissing(WalletType $type, ?int $teamId): void
    {
        if (($declared = $this->declaredRate($type)) === null || $type->rates()->where('team_id', $teamId)->exists()) {
            return;
        }

        try {
            Utils::getWalletRateModel()::create([
                'wallet_type_id' => $type->id,
                'team_id' => $teamId,
                ...$declared,
                'enabled' => true,
            ]);
        } catch (QueryException $exception) {
            // A concurrent request seeded the same row (same type and tenant); anything else is a real failure.
            if (! $this->isDuplicateError($exception)) {
                throw $exception;
            }
        }
    }

    /**
     * Give every declared type that is already in the database its rate row for one tenant, seeded
     * from the module declaration. The admin pages of the types call this when they open, so what they
     * show is what the first use would get; a row that exists is never touched.
     */
    public function seedMissingRateRows(?int $teamId): void
    {
        foreach ($this->declaredTypes as $module => $codes) {
            foreach (array_keys($codes) as $code) {
                if ($type = $this->findType($module, (string) $code)) {
                    $this->seedRateRowIfMissing($type, $teamId);
                }
            }
        }
    }

    // ============================== Tenant ==============================

    /**
     * Pin every following operation to one tenant. `null` is the platform (no tenant) and is only
     * reachable this way: it must be an explicit choice, never the result of a missing context.
     */
    public function forTenant(?int $teamId): static
    {
        $manager = clone $this;
        $manager->teamId = $teamId;
        $manager->teamIdLocked = true;

        return $manager;
    }

    /**
     * Tenant the current operation belongs to. The site mode or the panel tenancy decides whether
     * "no tenant" is a valid answer (platform) or a missing one.
     *
     * @throws InvalidSiteException|WalletException
     */
    public function teamId(): ?int
    {
        if ($this->teamIdLocked) {
            return $this->teamId;
        }

        $context = app(SiteContext::class);

        if ($site = $context->site()) {
            if ($site->mode === SiteMode::Aggregate) {
                throw new WalletException('Wallet operations are not allowed inside an aggregate site.');
            }

            return $site->mode === SiteMode::Tenant
                ? $this->tenantKey($context->tenant(), InvalidSiteException::tenantRequired($site->id()))
                : null;
        }

        if (is_in_panel()) {
            return Filament::getCurrentPanel()->hasTenancy()
                ? $this->tenantKey(Filament::getTenant(), new WalletException('The panel has tenancy enabled but no active tenant; pass it with forTenant().'))
                : null;
        }

        // Console and queue jobs have no context: in a multi-tenant app that must never read as "platform".
        if (SupportUtils::getTenantModel()) {
            throw new WalletException('No tenant in context; pass it explicitly with forTenant().');
        }

        return null;
    }

    protected function tenantKey(?Model $tenant, InvalidSiteException | WalletException $missing): ?int
    {
        return $tenant === null ? throw $missing : (int) $tenant->getKey();
    }

    // ============================== Reads ==============================

    /**
     * Owner's wallet of one type (read-only, never creates the row).
     */
    public function wallet(Model $owner, string $ref): ?Wallet
    {
        return $this->findWallet($owner, $this->type($ref), $this->teamId());
    }

    /**
     * Available balance (a missing wallet reads as 0).
     */
    public function balance(Model $owner, string $ref): int
    {
        return (int) ($this->wallet($owner, $ref)?->balance ?? 0);
    }

    /**
     * Frozen amount (a missing wallet reads as 0).
     */
    public function frozen(Model $owner, string $ref): int
    {
        return (int) ($this->wallet($owner, $ref)?->frozen ?? 0);
    }

    // ============================== Changes ==============================

    /**
     * Credit the wallet (`frozen` = true lands in the frozen amount, e.g. commission inside its after-sale window).
     *
     * `reverse` marks a credit that settles an earlier entry (a refund, a paid recharge order): the money
     * already moved on the other side, so it goes through even when the type is switched off; every other
     * credit is new earning and is refused then.
     *
     * @param  array<string, mixed>  $options  uuid / frozen / transaction_type (enum or registered custom value) / subject / causer / description / reverse / scopeable / meta
     */
    public function credit(Model $owner, string $ref, int $amount, array $options = []): WalletTransaction
    {
        $this->assertPositive($amount);

        $teamId = $this->teamId();
        $type = $this->type($ref);

        if (! ($options['reverse'] ?? false)) {
            $this->assertUsable($type, $teamId);
        }

        $wallet = $this->resolveOrCreateWallet($owner, $type, $teamId);

        $toFrozen = (bool) ($options['frozen'] ?? false);
        $transactionType = $options['transaction_type'] ?? ($toFrozen ? TransactionType::FrozenCredit : TransactionType::Recharge);

        return $this->mutate($wallet, $type, $transactionType, $amount, $toFrozen ? 0 : $amount, $toFrozen ? $amount : 0, $options);
    }

    /**
     * Debit the available balance (throws a user-facing message when it is not enough).
     *
     * `reverse` marks a debit that undoes an earlier entry (a refunded recharge order): the money
     * already went back on the other side, so it goes through even when the type is switched off;
     * every other debit is spending and is refused then.
     */
    public function debit(Model $owner, string $ref, int $amount, array $options = []): WalletTransaction
    {
        $this->assertPositive($amount);

        $teamId = $this->teamId();
        $type = $this->type($ref);

        if (! ($options['reverse'] ?? false)) {
            $this->assertUsable($type, $teamId);
        }

        $wallet = $this->resolveOrCreateWallet($owner, $type, $teamId);

        return $this->mutate($wallet, $type, $options['transaction_type'] ?? TransactionType::Consume, -$amount, -$amount, 0, $options);
    }

    /**
     * Freeze: available -> frozen (withdrawal risk control, after-sale lock).
     */
    public function freeze(Model $owner, string $ref, int $amount, array $options = []): WalletTransaction
    {
        return $this->moveFrozen($owner, $ref, $amount, TransactionType::Freeze, -$amount, -$amount, $amount, $options);
    }

    /**
     * Unfreeze: frozen -> available (commission becomes withdrawable).
     */
    public function unfreeze(Model $owner, string $ref, int $amount, array $options = []): WalletTransaction
    {
        return $this->moveFrozen($owner, $ref, $amount, TransactionType::Unfreeze, $amount, $amount, -$amount, $options);
    }

    /**
     * Spend the frozen amount directly (commission clawed back on an after-sale refund).
     */
    public function debitFrozen(Model $owner, string $ref, int $amount, array $options = []): WalletTransaction
    {
        return $this->moveFrozen($owner, $ref, $amount, TransactionType::FreezeConsume, -$amount, 0, -$amount, $options);
    }

    /**
     * Moving money between available and frozen is neither earning nor spending, so a switched-off
     * type still allows it.
     *
     * @param  \UnitEnum|string  $transactionType
     */
    protected function moveFrozen(Model $owner, string $ref, int $amount, $transactionType, int $amountDelta, int $balanceChange, int $frozenChange, array $options): WalletTransaction
    {
        $this->assertPositive($amount);

        $teamId = $this->teamId();
        $type = $this->type($ref);
        $wallet = $this->resolveOrCreateWallet($owner, $type, $teamId);

        return $this->mutate($wallet, $type, $transactionType, $amountDelta, $balanceChange, $frozenChange, $options);
    }

    /**
     * Transfer between two owners of the same type: two offsetting entries sharing a transfer serial,
     * locked in id order so concurrent transfers cannot deadlock.
     *
     * @return array{out: WalletTransaction, in: WalletTransaction}
     */
    public function transfer(Model $from, Model $to, string $ref, int $amount, array $options = []): array
    {
        $this->assertPositive($amount);

        // A transfer to yourself nets to zero and only leaves two offsetting entries in the ledger.
        if ($from->getMorphClass() === $to->getMorphClass() && $from->getKey() === $to->getKey()) {
            throw new WalletException('Cannot transfer to the same owner.');
        }

        $teamId = $this->teamId();
        $type = $this->type($ref);
        $this->assertUsable($type, $teamId);

        $fromWallet = $this->resolveOrCreateWallet($from, $type, $teamId);
        $toWallet = $this->resolveOrCreateWallet($to, $type, $teamId);

        // The serial is masked with the sender id: collisions shrink to one user's same-second concurrency.
        $transferSn = (string) ($options['transfer_sn'] ?? get_sn($from->getKey(), 'T'));
        $options['transfer_sn'] = $transferSn;

        $outUuid = "transfer-out:{$transferSn}";
        $inUuid = "transfer-in:{$transferSn}";

        try {
            return DB::transaction(function () use ($fromWallet, $toWallet, $type, $amount, $options, $outUuid, $inUuid) {
                if ($outExisting = $this->findTransaction($outUuid, lock: true)) {
                    // Idempotent replay: both legs were written by one transaction, so both must exist.
                    $inExisting = $this->findTransaction($inUuid)
                        ?? throw new WalletException("Transfer [{$transferSn}] is missing its incoming entry.");

                    return ['out' => $outExisting, 'in' => $inExisting];
                }

                // Primary-key order, so two opposite transfers cannot deadlock.
                $ids = collect([$fromWallet->id, $toWallet->id])->unique()->sort()->values()->all();
                $locked = Utils::getWalletModel()::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
                $fromLocked = $locked[$fromWallet->id];
                $toLocked = $locked[$toWallet->id];

                if ($fromLocked->balance < $amount) {
                    throw $this->insufficientAvailableException($type);
                }

                $out = $this->applyChange($fromLocked, TransactionType::TransferOut, -$amount, -$amount, 0, $options, $outUuid);
                $in = $this->applyChange($toLocked, TransactionType::TransferIn, $amount, $amount, 0, $options, $inUuid);

                return ['out' => $out, 'in' => $in];
            });
        } catch (QueryException $e) {
            if ($this->isDuplicateError($e)) {
                $out = $this->findTransaction($outUuid) ?? throw $e;
                $in = $this->findTransaction($inUuid) ?? throw $e;

                return ['out' => $out, 'in' => $in];
            }

            throw $e;
        }
    }

    // ============================== Conversion ==============================

    /**
     * Convert a currency amount into wallet units of one type. Resolves the type and the tenant of the
     * context, so the tenant's own rate row exists before the conversion reads it.
     *
     * @param  string  $rounding  up (deductions) / down / half_up
     * @return array{wallet_amount: int, snapshot: array<string, mixed>}
     */
    public function convertToWallet(int $minorAmount, string $fromCurrency, string $ref, string $rounding = 'half_up'): array
    {
        $teamId = $this->teamId();
        $type = $this->type($ref);

        $this->seedRateRowIfMissing($type, $teamId);

        return $this->conversion->convert($minorAmount, $fromCurrency, $type, $teamId, $rounding);
    }

    // ============================== Recharges ==============================

    /**
     * Create a recharge order priced from the wallet amount (reverse conversion, frozen at creation).
     *
     * Must run inside a site: its scope is frozen on the order and is what the pay record belongs to.
     * Unreviewed recharge code; see the Recharge model.
     *
     * @throws InvalidSiteException without a bound site
     */
    public function createRecharge(Model $owner, string $ref, int $walletAmount, ?string $payCurrency = null): Recharge
    {
        $this->assertPositive($walletAmount);

        $context = app(SiteContext::class);

        if (! $context->has()) {
            throw InvalidSiteException::noCurrentSite('wallet recharge');
        }

        $teamId = $this->teamId();
        $type = $this->type($ref);
        $this->assertUsable($type, $teamId);

        $payCurrency = strtoupper((string) ($payCurrency ?? (Utils::getConfig('recharge.currency') ?: $this->conversion->baseCurrency())));
        $payFee = $this->conversion->convertToCurrency($walletAmount, $type, $payCurrency, $teamId);
        $rate = $type->effectiveRate($teamId);

        return Utils::getRechargeModel()::create([
            'team_id' => $teamId,
            ...$context->scopeable(),
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            'wallet_type' => $type->ref,
            'wallet_amount' => $walletAmount,
            'pay_currency' => $payCurrency,
            'pay_fee' => sn_money()->fromMinor($payFee, $payCurrency),
            'rate_options' => $rate ? [
                'anchor_rate' => (string) $rate->anchor_rate,
                'anchor_currency' => strtoupper((string) $rate->anchor_currency),
                'wallet_decimals' => (int) $type->decimals,
            ] : [],
            'status' => Enums\RechargeStatus::Unpaid,
        ]);
    }

    // ============================== Reconciliation ==============================

    /**
     * Replay the ledger and compare it with the cached balances.
     *
     * @return array{wallets: int, mismatched: array<int, array<string, int>>}
     */
    public function reconcile(): array
    {
        $mismatched = [];
        $count = 0;

        Utils::getWalletModel()::query()->chunkById(100, function ($wallets) use (&$mismatched, &$count) {
            foreach ($wallets as $wallet) {
                $count++;

                $balance = 0;
                $frozen = 0;
                $chainOk = true;

                Utils::getWalletTransactionModel()::query()
                    ->where('wallet_id', $wallet->id)
                    ->orderBy('id')
                    ->chunkById(500, function ($transactions) use (&$balance, &$frozen, &$chainOk) {
                        foreach ($transactions as $transaction) {
                            $balance += (int) $transaction->balance_change;
                            $frozen += (int) $transaction->frozen_change;

                            if ((int) $transaction->balance_after !== $balance || (int) $transaction->frozen_after !== $frozen) {
                                $chainOk = false;
                            }
                        }
                    });

                if (! $chainOk || $balance !== (int) $wallet->balance || $frozen !== (int) $wallet->frozen) {
                    $mismatched[] = [
                        'wallet_id' => (int) $wallet->id,
                        'ledger_balance' => $balance,
                        'ledger_frozen' => $frozen,
                        'wallet_balance' => (int) $wallet->balance,
                        'wallet_frozen' => (int) $wallet->frozen,
                    ];
                }
            }
        });

        return ['wallets' => $count, 'mismatched' => $mismatched];
    }

    // ============================== Internals ==============================

    protected function findWallet(Model $owner, WalletType $type, ?int $teamId): ?Wallet
    {
        return Utils::getWalletModel()::query()
            ->where('dedupe_key', Wallet::dedupeKeyFor($teamId, $owner->getMorphClass(), $owner->getKey(), $type->id))
            ->first();
    }

    /**
     * Lazy-create the wallet row (unique key + retry on the race, so concurrent creates cannot double up).
     */
    protected function resolveOrCreateWallet(Model $owner, WalletType $type, ?int $teamId): Wallet
    {
        if ($wallet = $this->findWallet($owner, $type, $teamId)) {
            return $wallet;
        }

        try {
            return Utils::getWalletModel()::create([
                'team_id' => $teamId,
                'owner_type' => $owner->getMorphClass(),
                'owner_id' => $owner->getKey(),
                'wallet_type_id' => $type->id,
            ]);
        } catch (QueryException) {
            return $this->findWallet($owner, $type, $teamId) ?? throw new WalletException("Wallet for [{$type->ref}] could not be created.");
        }
    }

    /**
     * A switched-off type refuses new earning and spending for the tenant; nothing else. The tenant's
     * rate row is seeded first, since the switch may sit on that row.
     */
    protected function assertUsable(WalletType $type, ?int $teamId): void
    {
        $this->seedRateRowIfMissing($type, $teamId);

        if (! $type->isUsable($teamId)) {
            throw new WalletException(__('sn-wallet::wallet.errors.type_disabled', ['type' => $type->name]));
        }
    }

    /**
     * Atomic change on one wallet: uuid idempotency -> row lock -> floor check -> balance and entry in one transaction.
     *
     * @param  \UnitEnum|string  $transactionType  built-in TransactionType or a registered custom value
     */
    protected function mutate(Wallet $wallet, WalletType $walletType, $transactionType, int $amount, int $balanceChange, int $frozenChange, array $options): WalletTransaction
    {
        $uuid = (string) ($options['uuid'] ?? Str::uuid()->toString());

        try {
            return DB::transaction(function () use ($wallet, $walletType, $transactionType, $amount, $balanceChange, $frozenChange, $options, $uuid) {
                if ($existing = $this->findTransaction($uuid, lock: true)) {
                    return $existing;        // idempotent replay
                }

                $locked = Utils::getWalletModel()::query()->lockForUpdate()->findOrFail($wallet->id);

                if ($locked->balance + $balanceChange < 0) {
                    throw $this->insufficientAvailableException($walletType);
                }

                if ($locked->frozen + $frozenChange < 0) {
                    throw $this->insufficientFrozenException($walletType);
                }

                return $this->applyChange($locked, $transactionType, $amount, $balanceChange, $frozenChange, $options, $uuid);
            });
        } catch (QueryException $e) {
            if ($this->isDuplicateError($e)) {
                // Same uuid raced in: the unique key is the last line of defence, the balance was not touched.
                return $this->findTransaction($uuid) ?? throw $e;
            }

            throw $e;
        }
    }

    /**
     * Write the balance and the entry (must run inside the transaction and the row lock).
     *
     * @param  \UnitEnum|string  $transactionType  built-in TransactionType or a registered custom value
     */
    protected function applyChange(Wallet $wallet, $transactionType, int $amount, int $balanceChange, int $frozenChange, array $options, ?string $uuid = null): WalletTransaction
    {
        $wallet->balance += $balanceChange;
        $wallet->frozen += $frozenChange;
        $wallet->save();

        $subject = $options['subject'] ?? null;
        $causer = $options['causer'] ?? null;
        $scopeable = $this->scopeableOf($options);

        return Utils::getWalletTransactionModel()::create([
            'uuid' => $uuid ?? (string) Str::uuid(),
            'wallet_id' => $wallet->id,
            'team_id' => $wallet->team_id,
            'type' => $transactionType,
            'amount' => $amount,
            'balance_change' => $balanceChange,
            'frozen_change' => $frozenChange,
            'balance_after' => $wallet->balance,
            'frozen_after' => $wallet->frozen,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject ? $subject->getKey() : null,
            'causer_type' => $causer ? $causer->getMorphClass() : null,
            'causer_id' => $causer ? $causer->getKey() : null,
            'transfer_sn' => $options['transfer_sn'] ?? null,
            'description' => (string) ($options['description'] ?? ''),
            'options' => $options['meta'] ?? [],
            'scope_type' => $scopeable['scope_type'] ?? null,
            'scope_id' => $scopeable['scope_id'] ?? 0,
        ]);
    }

    /**
     * Site the entry is attributed to (the base scopeable of the bound site), kept for per-site reporting only.
     * An explicit `scopeable` in $options wins: an entry settling another one made on a different site
     * belongs to that site.
     *
     * @return array{scope_type: string, scope_id: int}|null
     */
    protected function scopeableOf(array $options): ?array
    {
        if (array_key_exists('scopeable', $options)) {
            return $options['scopeable'] ?: null;
        }

        $context = app(SiteContext::class);

        return $context->has() ? ($context->scopeable() ?: null) : null;
    }

    protected function findTransaction(string $uuid, bool $lock = false): ?WalletTransaction
    {
        $query = Utils::getWalletTransactionModel()::query()->where('uuid', $uuid);

        $lock && $query->lockForUpdate();

        return $query->first();
    }

    /**
     * User-facing: translated here with the type name, so callers hand getMessage() to the frontend as is.
     */
    protected function insufficientAvailableException(WalletType $type): WalletException
    {
        return new WalletException(__('sn-wallet::wallet.errors.insufficient_available', ['type' => $type->name]));
    }

    protected function insufficientFrozenException(WalletType $type): WalletException
    {
        return new WalletException(__('sn-wallet::wallet.errors.insufficient_frozen', ['type' => $type->name]));
    }

    protected function assertPositive(int $amount): void
    {
        if ($amount <= 0) {
            throw new WalletException('Amount must be positive.');
        }
    }

    protected function isDuplicateError(QueryException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'Duplicate entry') || str_contains($message, 'UNIQUE constraint failed');
    }
}
