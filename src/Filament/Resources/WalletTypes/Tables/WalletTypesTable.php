<?php

namespace Wsmallnews\Wallet\Filament\Resources\WalletTypes\Tables;

use Filament\Actions\ViewAction;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Wsmallnews\Support\Filament\Actions\ActionComponents;
use Wsmallnews\Support\Filament\Filters\FilterComponents;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\BaseResource;
use Wsmallnews\Wallet\Support\Utils;

class WalletTypesTable
{
    public static function configure(Table $table): Table
    {
        // View only: a type exists once its module declares it in code, and is never deleted
        // (wallets and ledger entries reference it).
        return $table
            ->columns([
                static::idColumn(),
                static::moduleColumn(),
                static::codeColumn(),
                static::nameColumn(),
                static::currencyCodeColumn(),
                static::decimalsColumn(),
                static::anchorRateColumn(),
                static::usableColumn(),
                static::createdAtColumn(),
                static::updatedAtColumn(),
            ])
            ->defaultSort('id', 'asc')
            ->searchPlaceholder(__('sn-wallet::wallet.wallet_types.wallet_type_table.search_placeholder'))
            ->filtersFormWidth(Width::Medium)
            ->filters([
                static::moduleFilter(),
                ...FilterComponents::createUpdateRangeFilter(),
            ])
            ->recordActions([
                ...ActionComponents::recordActions([
                    ViewAction::make(),
                ]),
            ])
            ->toolbarActions([])
            ->striped();
    }

    // ========================= Columns =========================

    protected static function idColumn(): TextColumn
    {
        return TextColumn::make('id')
            ->label('ID')
            ->searchable()
            ->sortable()
            ->alignCenter()
            ->toggleable();
    }

    protected static function moduleColumn(): TextColumn
    {
        return TextColumn::make('module')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.module'))
            ->searchable()
            ->badge()
            ->copyable();
    }

    protected static function codeColumn(): TextColumn
    {
        return TextColumn::make('code')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.code'))
            ->searchable()
            ->badge()
            ->copyable();
    }

    protected static function nameColumn(): TextColumn
    {
        return TextColumn::make('name')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.name'))
            ->searchable();
    }

    protected static function currencyCodeColumn(): TextColumn
    {
        return TextColumn::make('currency_code')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.currency_code'))
            ->badge()
            ->alignCenter();
    }

    protected static function decimalsColumn(): TextColumn
    {
        return TextColumn::make('decimals')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.decimals'))
            ->alignCenter()
            ->toggleable();
    }

    /** The rate row of the panel's scope: the tenant's own in a tenant panel, the platform's otherwise. */
    protected static function anchorRateColumn(): TextColumn
    {
        return TextColumn::make('anchor_rate')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.anchor_rate'))
            ->state(fn ($record) => BaseResource::scopeRate($record)?->formatAnchor() ?? '—')
            ->alignCenter()
            ->toggleable();
    }

    protected static function usableColumn(): IconColumn
    {
        return IconColumn::make('usable')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.usable'))
            ->state(fn ($record) => $record->isUsable(current_tenant()?->getKey()))
            ->boolean()
            ->alignCenter();
    }

    protected static function createdAtColumn(): TextColumn
    {
        return TextColumn::make('created_at')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.created_at'))
            ->sortable()
            ->toggleable();
    }

    protected static function updatedAtColumn(): TextColumn
    {
        return TextColumn::make('updated_at')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.updated_at'))
            ->sortable()
            ->toggleable()
            ->toggledHiddenByDefault();
    }

    // ========================= Filters =========================

    protected static function moduleFilter(): SelectFilter
    {
        return SelectFilter::make('module')
            ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.module'))
            ->options(fn () => Utils::getWalletTypeModel()::query()->distinct()->orderBy('module')->pluck('module', 'module')->all());
    }
}
