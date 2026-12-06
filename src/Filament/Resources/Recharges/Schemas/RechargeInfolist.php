<?php

namespace Wsmallnews\Wallet\Filament\Resources\Recharges\Schemas;

use Filament\Infolists;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Wsmallnews\Wallet\WalletManager;

/** Unreviewed recharge code; see the Recharge model. */
class RechargeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make()->columns(3)->schema([
                Infolists\Components\TextEntry::make('id')->label('ID'),
                Infolists\Components\TextEntry::make('owner_type')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.owner'))
                    ->formatStateUsing(fn ($record) => $record->owner?->getSnName() ?? "{$record->owner_type}#{$record->owner_id}"),
                Infolists\Components\TextEntry::make('wallet_type')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.wallet_type'))
                    ->badge(),
                Infolists\Components\TextEntry::make('wallet_amount')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.wallet_amount'))
                    ->formatStateUsing(fn ($record) => app(WalletManager::class)->type((string) $record->wallet_type, false)?->format((int) $record->wallet_amount) ?? $record->wallet_amount),
                Infolists\Components\TextEntry::make('pay_fee')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.pay_fee'))
                    ->formatStateUsing(fn ($record) => sn_money()->decimal($record->pay_fee, $record->getPayCurrency()) . ' ' . $record->getPayCurrency()),
                Infolists\Components\TextEntry::make('status')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.status'))
                    ->badge(),
                Infolists\Components\TextEntry::make('scope_type')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.scope'))
                    ->formatStateUsing(fn ($record) => "{$record->scope_type}#{$record->scope_id}"),
                Infolists\Components\TextEntry::make('paid_at')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.paid_at')),
                Infolists\Components\TextEntry::make('created_at')
                    ->label(__('sn-wallet::wallet.recharges.recharge_table.created_at')),
            ]),
        ]);
    }
}
