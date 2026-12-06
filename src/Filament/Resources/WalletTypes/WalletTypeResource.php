<?php

namespace Wsmallnews\Wallet\Filament\Resources\WalletTypes;

use Closure;
use Filament\Tables\Table;
use Wsmallnews\Support\Filament\Concerns\CanBeConfigured;
use Wsmallnews\Support\Filament\Resources\ResourceConfiguration;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\Pages\ListWalletTypes;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\Pages\ViewWalletType;

final class WalletTypeResource extends BaseResource
{
    use CanBeConfigured;

    protected static ?string $configurationClass = ResourceConfiguration::class;

    public static function getPages(): array
    {
        // No create and no edit page on purpose: a type only exists once its module declares it in code.
        return [
            'index' => ListWalletTypes::route('/'),
            'view' => ViewWalletType::route('/{record}'),
        ];
    }

    public static function table(Table $table): Table
    {
        $resolveTable = self::resolveCustomProperty('table');

        return $resolveTable instanceof Closure ? $resolveTable($table, self::class) : parent::table($table);
    }
}
