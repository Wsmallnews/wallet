<?php

namespace Wsmallnews\Wallet\Filament\Resources\WalletTypes;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\Schemas\WalletTypeInfolist;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\Tables\WalletTypesTable;
use Wsmallnews\Wallet\Models\WalletRate;
use Wsmallnews\Wallet\Models\WalletType;
use Wsmallnews\Wallet\Support\Utils;
use Wsmallnews\Wallet\WalletManager;

/** Wallet types are a read-only dictionary: a module declares them in code, operators only switch them. */
abstract class BaseResource extends Resource
{
    /** Wallet types are a global dictionary (no team_id column): never add a tenant scope. */
    protected static bool $isScopedToTenant = false;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string | BackedEnum | null $activeNavigationIcon = Heroicon::CreditCard;

    protected static ?string $slug = 'wallet-types';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 2;

    public static function getModel(): string
    {
        return Utils::getWalletTypeModel();
    }

    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? __('sn-wallet::wallet.wallet_types.wallet_type_resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? __('sn-wallet::wallet.wallet_types.wallet_type_resource.plural_model_label');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? __('sn-wallet::wallet.wallet_types.wallet_type_resource.navigation_label');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return static::$navigationGroup ?? __('sn-wallet::wallet.global_default.navigation_group');
    }

    public static function infolist(Schema $schema): Schema
    {
        return WalletTypeInfolist::configure($schema);
    }

    /**
     * The one rate row that counts in this panel: the tenant's own in a tenant panel, the platform's otherwise.
     */
    public static function scopeRate(WalletType $record): ?WalletRate
    {
        return $record->effectiveRate(current_tenant()?->getKey());
    }

    /**
     * Called when the admin pages of the types open: the rows of the panel's scope are seeded from the
     * declarations, so a declared type never shows as unusable here merely because nobody has used it
     * in this tenant yet. An existing row is never touched.
     */
    public static function seedScopeRates(): void
    {
        app(WalletManager::class)->seedMissingRateRows(current_tenant()?->getKey());
    }

    /**
     * Whether the row still carries the module's declared rate.
     *
     * @return array{label: string, color: string}
     */
    public static function rateState(WalletType $record): array
    {
        $declared = app(WalletManager::class)->declaredRate($record);

        if ($declared === null) {
            return ['label' => __('sn-wallet::wallet.wallet_types.rate_actions.not_declared'), 'color' => 'gray'];
        }

        $rate = static::scopeRate($record);

        return $rate !== null && $rate->differsFrom($declared)
            ? ['label' => __('sn-wallet::wallet.wallet_types.rate_actions.is_customized'), 'color' => 'warning']
            : ['label' => __('sn-wallet::wallet.wallet_types.rate_actions.is_declared'), 'color' => 'gray'];
    }

    public static function table(Table $table): Table
    {
        return WalletTypesTable::configure($table);
    }
}
