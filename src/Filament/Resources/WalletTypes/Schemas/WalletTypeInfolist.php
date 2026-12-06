<?php

namespace Wsmallnews\Wallet\Filament\Resources\WalletTypes\Schemas;

use Filament\Infolists;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\BaseResource;
use Wsmallnews\Wallet\Models\WalletType;

class WalletTypeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make()->columns(3)->schema([
                Infolists\Components\TextEntry::make('id')->label('ID'),
                Infolists\Components\TextEntry::make('module')
                    ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.module'))
                    ->badge(),
                Infolists\Components\TextEntry::make('code')
                    ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.code'))
                    ->badge(),
                Infolists\Components\TextEntry::make('name')
                    ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.name')),
                Infolists\Components\TextEntry::make('currency_code')
                    ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.currency_code'))
                    ->badge(),
                Infolists\Components\TextEntry::make('decimals')
                    ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.decimals')),
                Infolists\Components\IconEntry::make('enabled')
                    ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.global_enabled'))
                    ->boolean(),
                Infolists\Components\TextEntry::make('created_at')
                    ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.created_at')),
            ]),

            Schemas\Components\Section::make(__('sn-wallet::wallet.wallet_types.rate_actions.scope_section'))
                ->description(__('sn-wallet::wallet.wallet_types.rate_actions.scope_description'))
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('anchor_rate')
                        ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.anchor_rate'))
                        ->state(fn (WalletType $record) => BaseResource::scopeRate($record)?->formatAnchor() ?? '—'),
                    Infolists\Components\IconEntry::make('rate_enabled')
                        ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.scope_enabled'))
                        ->state(fn (WalletType $record) => BaseResource::scopeRate($record)?->enabled ?? false)
                        ->boolean(),
                    Infolists\Components\TextEntry::make('rate_state')
                        ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.rate_state'))
                        ->formatStateUsing(fn (WalletType $record) => BaseResource::rateState($record)['label'])
                        ->color(fn (WalletType $record) => BaseResource::rateState($record)['color'])
                        ->badge(),
                ]),
        ]);
    }
}
