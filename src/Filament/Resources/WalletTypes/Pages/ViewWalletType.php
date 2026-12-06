<?php

namespace Wsmallnews\Wallet\Filament\Resources\WalletTypes\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\BaseResource;
use Wsmallnews\Wallet\Filament\Resources\WalletTypes\WalletTypeResource;
use Wsmallnews\Wallet\Models\WalletRate;
use Wsmallnews\Wallet\WalletManager;

/**
 * The type itself is read-only; its one rate row of the panel's scope is managed from here.
 *
 * In a tenant panel that row is the tenant's own, in a platform panel the platform's. Which one is
 * never a choice made on this page: it follows the panel.
 */
class ViewWalletType extends ViewRecord
{
    protected static string $resource = WalletTypeResource::class;

    public function mount(int | string $record): void
    {
        parent::mount($record);

        BaseResource::seedScopeRates();
    }

    /**
     * @return array<Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        $teamId = current_tenant()?->getKey();

        $rate = fn (): ?WalletRate => BaseResource::scopeRate($this->getRecord());
        $declared = fn (): ?array => app(WalletManager::class)->declaredRate($this->getRecord());
        $isEnabled = fn (): bool => $rate()?->enabled ?? false;

        return [
            Actions\Action::make('toggleEnabled')
                ->label(fn () => __('sn-wallet::wallet.wallet_types.rate_actions.' . ($isEnabled() ? 'disable' : 'enable')))
                ->icon(fn () => $isEnabled() ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                ->color(fn () => $isEnabled() ? 'danger' : 'primary')
                // A type without a declared rate has no row to carry a switch
                ->visible(fn () => $declared() !== null)
                ->requiresConfirmation(fn () => $isEnabled())
                ->modalDescription(__('sn-wallet::wallet.wallet_types.rate_actions.disable_modal'))
                ->action(function () use ($teamId, $isEnabled): void {
                    app(WalletManager::class)->setRateEnabled($this->getRecord(), ! $isEnabled(), $teamId);

                    Notification::make()->success()
                        ->title(__('sn-wallet::wallet.wallet_types.rate_actions.' . ($isEnabled() ? 'enabled' : 'disabled')))
                        ->send();
                }),

            Actions\Action::make('editRate')
                ->label(__('sn-wallet::wallet.wallet_types.rate_actions.edit'))
                ->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn () => $declared() !== null)
                ->modalHeading(__('sn-wallet::wallet.wallet_types.rate_actions.edit'))
                ->schema([
                    Forms\Components\TextInput::make('anchor_rate')
                        ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.anchor_rate'))
                        ->helperText(__('sn-wallet::wallet.wallet_types.rate_actions.edit_rate_helper'))
                        ->required()
                        ->rules(['regex:/^(?=.*[1-9])\d{1,12}(\.\d{1,8})?$/']),
                    Forms\Components\TextInput::make('anchor_currency')
                        ->label(__('sn-wallet::wallet.wallet_types.wallet_type_table.anchor_currency'))
                        ->helperText(__('sn-wallet::wallet.wallet_types.rate_actions.edit_currency_helper'))
                        ->required()
                        ->maxLength(3)
                        ->rules(['alpha']),
                ])
                ->fillForm(fn (): array => [
                    'anchor_rate' => (string) ($rate()?->anchor_rate ?? $declared()['anchor_rate']),
                    'anchor_currency' => (string) ($rate()?->anchor_currency ?? $declared()['anchor_currency']),
                ])
                ->action(function (array $data) use ($teamId): void {
                    app(WalletManager::class)->setRate($this->getRecord(), (string) $data['anchor_rate'], (string) $data['anchor_currency'], $teamId);

                    Notification::make()->success()->title(__('sn-wallet::wallet.wallet_types.rate_actions.saved'))->send();
                }),

            // Only offered once the row drifted from the declaration: a later change to the
            // declaration never reaches the row until someone comes here
            Actions\Action::make('restoreRate')
                ->label(__('sn-wallet::wallet.wallet_types.rate_actions.restore'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn () => $declared() !== null && ($row = $rate()) !== null && $row->differsFrom($declared()))
                ->requiresConfirmation()
                ->modalDescription(__('sn-wallet::wallet.wallet_types.rate_actions.restore_modal'))
                ->action(function () use ($teamId): void {
                    app(WalletManager::class)->restoreDeclaredRate($this->getRecord(), $teamId);

                    Notification::make()->success()->title(__('sn-wallet::wallet.wallet_types.rate_actions.restored'))->send();
                }),
        ];
    }
}
