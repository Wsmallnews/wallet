<?php

namespace Wsmallnews\Wallet\Services;

use Money\Money;
use Wsmallnews\Pay\Contracts\BalanceProvider;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;
use Wsmallnews\Wallet\Enums\TransactionType;
use Wsmallnews\Wallet\WalletManager;

/**
 * The balances behind pay's wallet channel; pay only knows the BalanceProvider contract.
 * Charges convert in `up` mode and snapshot every conversion input: refunds settle against that
 * snapshot and never convert again.
 */
class WalletBalanceProvider implements BalanceProvider
{
    public function __construct(
        protected WalletManager $wallets,
        protected ConversionService $conversion,
    ) {}

    public function methods(): array
    {
        return $this->wallets->declaredRefs();
    }

    public function methodLabel(string $method): ?string
    {
        return $this->wallets->type($method, shouldException: false)?->name;
    }

    public function supports(string $method): bool
    {
        return $this->wallets->type($method, shouldException: false) !== null;
    }

    public function sufficient(HasSnIdentifiable $payer, string $method, Money $amount): bool
    {
        $converted = $this->wallets->convertToWallet(sn_money()->minor($amount), $this->currency($amount), $method, 'up');

        return $this->wallets->balance($payer, $method) >= $converted['wallet_amount'];
    }

    public function charge(HasSnIdentifiable $payer, string $method, Money $amount, array $context): array
    {
        /** @var PayRecord $record */
        $record = $context['record'];

        $wallets = $this->ofRecord($record);
        $type = $wallets->type($method);
        $converted = $wallets->convertToWallet(sn_money()->minor($amount), $this->currency($amount), $method, 'up');

        $transaction = $wallets->debit($payer, $method, $converted['wallet_amount'], [
            'uuid' => "pay:{$record->pay_sn}",
            'transaction_type' => TransactionType::Consume,
            'subject' => $record->payable()->first(),
            'description' => __('sn-wallet::wallet.transactions.consume_description', ['pay_sn' => $record->pay_sn]),
            'scopeable' => $this->scopeable($record),
            'meta' => [
                'pay_sn' => $record->pay_sn,
                'channel' => $record->channel,
                'method' => $method,
            ],
        ]);

        $snapshot = $converted['snapshot'];

        return [
            'wallet_amount' => $converted['wallet_amount'],
            'wallet_currency' => $type->currency_code,
            'wallet_type' => $type->ref,
            'rate' => [
                'anchor' => (string) $snapshot['anchor_rate'],
                'exchange' => $snapshot['exchange_rate'],
            ],
            'transaction_id' => $transaction->uuid,
            'snapshot' => $snapshot,
        ];
    }

    /** Currency balances are returned before points: their value is fixed, a point's is not. */
    public function refundPriority(string $method): int
    {
        $currency = $this->wallets->type($method, shouldException: false)?->currency_code;

        return $currency === $this->conversion->baseCurrency() ? 0 : 10;
    }

    public function refundUnits(array $snapshot, Money $amount): int
    {
        return $this->conversion->reverseBySnapshot(
            sn_money()->minor($amount),
            $snapshot['snapshot'] ?? $snapshot,
        );
    }

    public function credit(HasSnIdentifiable $payer, string $method, int $units, array $context): array
    {
        /** @var Refund $refund */
        $refund = $context['refund'];
        /** @var PayRecord $record */
        $record = $context['record'];

        $wallets = $this->ofRecord($record);

        $transaction = $wallets->credit($payer, $method, $units, [
            'uuid' => "refund:{$refund->refund_sn}",
            'transaction_type' => TransactionType::Refund,
            'subject' => $refund,
            'description' => __('sn-wallet::wallet.transactions.refund_description', ['refund_sn' => $refund->refund_sn]),
            'reverse' => true,
            'scopeable' => $this->scopeable($record),
            'meta' => [
                'refund_sn' => $refund->refund_sn,
                'pay_sn' => $record->pay_sn,
            ],
        ]);

        return [
            'wallet_amount' => $units,
            'wallet_currency' => $wallets->type($method)->currency_code,
            'transaction_id' => $transaction->uuid,
        ];
    }

    /** The manager pinned to the row's tenant: ownership is read from the record, never from the request. */
    protected function ofRecord(PayRecord $record): WalletManager
    {
        return $this->wallets->forTenant($record->team_id === null ? null : (int) $record->team_id);
    }

    protected function currency(Money $amount): string
    {
        return $amount->getCurrency()->getCode();
    }

    /** @return array{scope_type: string|null, scope_id: int} */
    protected function scopeable(PayRecord $record): array
    {
        return ['scope_type' => $record->scope_type, 'scope_id' => (int) $record->scope_id];
    }
}
