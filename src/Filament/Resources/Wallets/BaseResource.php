<?php

namespace Wsmallnews\Wallet\Filament\Resources\Wallets;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use Wsmallnews\Wallet\Filament\Resources\Wallets\RelationManagers\TransactionsRelationManager;
use Wsmallnews\Wallet\Filament\Resources\Wallets\Schemas\WalletInfolist;
use Wsmallnews\Wallet\Filament\Resources\Wallets\Tables\WalletsTable;
use Wsmallnews\Wallet\Support\Utils;

abstract class BaseResource extends Resource
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string | BackedEnum | null $activeNavigationIcon = Heroicon::Wallet;

    protected static ?string $slug = 'wallets';

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 1;

    public static function getModel(): string
    {
        return Utils::getWalletModel();
    }

    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? __('sn-wallet::wallet.wallets.wallet_resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? __('sn-wallet::wallet.wallets.wallet_resource.plural_model_label');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? __('sn-wallet::wallet.wallets.wallet_resource.navigation_label');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return static::$navigationGroup ?? __('sn-wallet::wallet.global_default.navigation_group');
    }

    public static function table(Table $table): Table
    {
        return WalletsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return WalletInfolist::configure($schema);
    }

    /**
     * @return array<class-string>
     */
    public static function getRelations(): array
    {
        return [
            TransactionsRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->scopeTenant();
    }
}
