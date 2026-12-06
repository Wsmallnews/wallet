<?php

namespace Wsmallnews\Wallet\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Money\Money;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Data\PaymentApplied;
use Wsmallnews\Pay\Data\RefundApplied;
use Wsmallnews\Pay\Enums\PayableStatus;
use Wsmallnews\Pay\Enums\RefundStatus;
use Wsmallnews\Pay\Models\Concerns\HasPayments;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Support\Casts\MoneyCast;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;
use Wsmallnews\Wallet\Enums\RechargeStatus;
use Wsmallnews\Wallet\Enums\TransactionType;
use Wsmallnews\Wallet\WalletManager;

/**
 * Online recharge order: created inside a site, paid through the pay package, credited once paid.
 *
 * Unreviewed recharge code: re-review the whole flow when recharge is built (this model, RechargeStatus,
 * the Recharges resource, WalletManager::createRecharge(), ConversionService::convertToCurrency(), the `recharge` config).
 *
 * The scope pair is frozen at creation and is what the resulting pay record belongs to.
 */
class Recharge extends SupportModel implements Payable
{
    use HasPayments;

    protected $table = 'sn_wallet_recharges';

    protected $casts = [
        'wallet_amount' => 'integer',
        'pay_fee' => MoneyCast::class . ':pay_currency',
        'rate_options' => 'array',
        'status' => RechargeStatus::class,
        'paid_at' => 'datetime',
    ];

    // getScopeable() comes from SupportModel's SiteScope: it reads the frozen scope columns.

    public function getPayableNo(): string
    {
        return "recharge-{$this->getKey()}";
    }

    public function getPayableTitle(): string
    {
        return (string) __('sn-wallet::wallet.recharges.payable_title');
    }

    public function getPayableAmount(): Money
    {
        return $this->pay_fee;
    }

    public function getPayableExpiredAt(): ?CarbonImmutable
    {
        return null;
    }

    public function getPayableStatus(): PayableStatus
    {
        return match ($this->status) {
            RechargeStatus::Unpaid => PayableStatus::Pending,
            RechargeStatus::Closed => PayableStatus::Closed,
            default => PayableStatus::Paid,
        };
    }

    /**
     * Pay currency (frozen at creation).
     */
    public function getPayCurrency(): string
    {
        return $this->pay_currency ?: sn_money()->defaultCurrency();
    }

    public function isPaid(): bool
    {
        return $this->status === RechargeStatus::Paid;
    }

    /** Credit the wallet once fully paid (idempotent); runs inside pay's settlement transaction with this row locked. */
    public function acceptPayment(PayRecord $record, PaymentApplied $payment): void
    {
        if (! $payment->fulfilled || $this->isPaid()) {
            return;
        }

        // Settles a recharge that was already authorised and paid, so it goes through even
        // when the type has been switched off since. The tenant and site come from this row:
        // a payment callback has no request context.
        $this->wallets()->credit($this->owner()->first(), $this->wallet_type, (int) $this->wallet_amount, [
            'uuid' => "recharge:{$this->id}",
            'transaction_type' => TransactionType::Recharge,
            'subject' => $this,
            'description' => __('sn-wallet::wallet.recharges.credit_description'),
            'reverse' => true,
            'scopeable' => $this->getScopeable(),
        ]);

        $this->status = RechargeStatus::Paid;
        $this->paid_at = now();
        $this->save();
    }

    /** A refund took the paid money back, so the units it bought are taken back in proportion. */
    public function acceptRefund(Refund $refund, RefundApplied $refundState): void
    {
        if ($refundState->stranded) {
            return;
        }

        $units = $this->revocableUnits($refundState);

        if ($units > 0) {
            $this->wallets()->debit($this->owner()->first(), $this->wallet_type, $units, [
                'uuid' => "recharge-refund:{$refund->id}",
                'transaction_type' => TransactionType::Refund,
                'subject' => $this,
                'description' => __('sn-wallet::wallet.recharges.refund_description'),
                'reverse' => true,
                'scopeable' => $this->getScopeable(),
            ]);
        }

        // Kept with the refund, so a later refund knows how much is already taken back.
        $refund->channel_data = array_merge($refund->channel_data ?? [], ['recharge' => ['units' => $units]]);
        $refund->save();

        if ($refundState->isFullyRefunded()) {
            $this->status = RechargeStatus::Refunded;
            $this->save();
        }
    }

    /**
     * Units this refund takes back: the share of the credit the money returned so far has paid
     * for, judged on the running total so rounding leaves nothing behind.
     */
    protected function revocableUnits(RefundApplied $refundState): int
    {
        $total = sn_money()->minor($this->pay_fee);

        if ($total <= 0) {
            return 0;
        }

        $revoked = $this->payRefunds()->getQuery()
            ->whereIn('status', [RefundStatus::Succeeded])
            ->get()
            ->sum(fn (Refund $refund) => (int) ($refund->channel_data['recharge']['units'] ?? 0));

        return max(0, intdiv((int) $this->wallet_amount * sn_money()->minor($refundState->refunded), $total) - $revoked);
    }

    /** The tenant and site come from this row: a payment callback has no request context. */
    protected function wallets(): WalletManager
    {
        return app(WalletManager::class)->forTenant($this->team_id === null ? null : (int) $this->team_id);
    }

    /**
     * Recharge beneficiary (the wallet owner).
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Tenant.
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }
}
