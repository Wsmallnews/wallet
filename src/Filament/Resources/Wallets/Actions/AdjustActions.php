<?php

namespace Wsmallnews\Wallet\Filament\Resources\Wallets\Actions;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Wsmallnews\Wallet\Enums\TransactionType;
use Wsmallnews\Wallet\Exceptions\WalletException;
use Wsmallnews\Wallet\Models\Wallet;
use Wsmallnews\Wallet\WalletManager;

/** Manual adjustment of one wallet (credit / debit / freeze / unfreeze), always through the ledger. */
class AdjustActions
{
    /**
     * @return array<Action>
     */
    public static function actions(): array
    {
        return [
            static::creditAction(),
            static::debitAction(),
            static::freezeAction(),
            static::unfreezeAction(),
        ];
    }

    public static function creditAction(): Action
    {
        return static::makeAdjustAction('wallet_credit', 'credit', 'success', Heroicon::OutlinedPlusCircle);
    }

    public static function debitAction(): Action
    {
        return static::makeAdjustAction('wallet_debit', 'debit', 'danger', Heroicon::OutlinedMinusCircle);
    }

    public static function freezeAction(): Action
    {
        return static::makeAdjustAction('wallet_freeze', 'freeze', 'warning', Heroicon::OutlinedLockClosed);
    }

    public static function unfreezeAction(): Action
    {
        return static::makeAdjustAction('wallet_unfreeze', 'unfreeze', 'primary', Heroicon::OutlinedLockOpen);
    }

    protected static function makeAdjustAction(string $name, string $method, string $color, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label(__('sn-wallet::wallet.wallets.actions.' . $method))
            ->icon($icon)
            ->color($color)
            ->schema(function (Wallet $record): array {
                $decimals = max((int) ($record->walletType?->decimals ?? 0), 0);

                return [
                    // Whole units only when the type has no decimals: `\d{1,0}` is not a valid pattern.
                    Forms\Components\TextInput::make('amount')
                        ->label(__('sn-wallet::wallet.wallets.actions.amount'))
                        ->helperText($record->walletType?->format(0))
                        ->numeric()
                        ->step($decimals > 0 ? 1 / (10 ** $decimals) : 1)
                        ->minValue(0)
                        ->required()
                        ->rules(['regex:/^\d{1,12}' . ($decimals > 0 ? '(\.\d{1,' . $decimals . '})?' : '') . '$/']),
                    Forms\Components\Textarea::make('description')
                        ->label(__('sn-wallet::wallet.wallets.actions.description'))
                        ->placeholder(__('sn-wallet::wallet.wallets.actions.description_placeholder'))
                        ->required()
                        ->maxLength(200),
                ];
            })
            ->action(function (array $data, Action $action) use ($method): void {
                /** @var Wallet $record */
                $record = $action->getRecord();

                $decimals = max((int) ($record->walletType?->decimals ?? 0), 0);
                $minor = (int) bcmul((string) $data['amount'], bcpow('10', (string) $decimals));

                $options = [
                    'transaction_type' => TransactionType::Adjust,
                    'causer' => Filament::auth()->user(),
                    'description' => (string) $data['description'],
                ];

                // The wallet row already names its tenant; the panel's tenant is not re-derived here.
                /** @var WalletManager $wallets */
                $wallets = app(WalletManager::class)->forTenant($record->team_id);
                $ref = (string) $record->walletType?->ref;

                try {
                    match ($method) {
                        'credit' => $wallets->credit($record->owner, $ref, $minor, $options),
                        'debit' => $wallets->debit($record->owner, $ref, $minor, $options),
                        'freeze' => $wallets->freeze($record->owner, $ref, $minor, $options),
                        'unfreeze' => $wallets->unfreeze($record->owner, $ref, $minor, $options),
                    };
                } catch (WalletException $exception) {
                    // The message is translated at its throw point: hand it to the admin as is.
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(__('sn-wallet::wallet.wallets.actions.' . $method . '_success'))
                    ->send();
            });
    }
}
