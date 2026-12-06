<?php

namespace Wsmallnews\Wallet\Filament\Resources\Wallets\Schemas;

use Filament\Infolists;
use Filament\Schemas;
use Filament\Schemas\Schema;

class WalletInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make()->columns(3)->schema([
                Infolists\Components\TextEntry::make('id')->label('ID'),
                Infolists\Components\TextEntry::make('owner_type')
                    ->label(__('sn-wallet::wallet.wallets.wallet_table.owner'))
                    ->formatStateUsing(fn ($record) => $record->owner?->getSnName() ?? "{$record->owner_type}#{$record->owner_id}"),
                Infolists\Components\TextEntry::make('walletType.name')
                    ->label(__('sn-wallet::wallet.wallets.wallet_table.wallet_type'))
                    ->formatStateUsing(fn ($record) => "{$record->walletType?->name}（{$record->walletType?->code}）"),
                Infolists\Components\TextEntry::make('balance')
                    ->label(__('sn-wallet::wallet.wallets.wallet_table.balance'))
                    ->formatStateUsing(fn ($record) => $record->formatBalance()),
                Infolists\Components\TextEntry::make('frozen')
                    ->label(__('sn-wallet::wallet.wallets.wallet_table.frozen'))
                    ->formatStateUsing(fn ($record) => $record->formatFrozen()),
                Infolists\Components\TextEntry::make('created_at')
                    ->label(__('sn-wallet::wallet.wallets.wallet_table.created_at')),
            ]),
        ]);
    }
}
