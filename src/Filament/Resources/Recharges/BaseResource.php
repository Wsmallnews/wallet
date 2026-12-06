<?php

namespace Wsmallnews\Wallet\Filament\Resources\Recharges;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use Wsmallnews\Wallet\Filament\Resources\Recharges\Schemas\RechargeInfolist;
use Wsmallnews\Wallet\Filament\Resources\Recharges\Tables\RechargesTable;
use Wsmallnews\Wallet\Support\Utils;

/** Unreviewed recharge code; see the Recharge model. */
abstract class BaseResource extends Resource
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string | BackedEnum | null $activeNavigationIcon = Heroicon::Banknotes;

    protected static ?string $slug = 'wallet-recharges';

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 4;

    public static function getModel(): string
    {
        return Utils::getRechargeModel();
    }

    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? __('sn-wallet::wallet.recharges.recharge_resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? __('sn-wallet::wallet.recharges.recharge_resource.plural_model_label');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? __('sn-wallet::wallet.recharges.recharge_resource.navigation_label');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return static::$navigationGroup ?? __('sn-wallet::wallet.global_default.navigation_group');
    }

    public static function table(Table $table): Table
    {
        return RechargesTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return RechargeInfolist::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->scopeTenant();
    }
}
