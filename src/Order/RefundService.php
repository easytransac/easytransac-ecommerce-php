<?php

namespace EasyTransac\Commerce\Order;

use EasyTransac\Commerce\Api\ApiResult;
use EasyTransac\Commerce\Api\Gateway;
use EasyTransac\Commerce\Support\Money;
use InvalidArgumentException;

/**
 * Refund asked from the shop back office.
 */
final class RefundService
{
    /** @var Gateway */
    private $gateway;

    public function __construct(Gateway $gateway)
    {
        $this->gateway = $gateway;
    }

    /**
     * The transaction is read first: the refundable amount is the lowest of what the shop and the API know, so that
     * an order held for review, a refund recorded late or a second click can't refund more than was charged.
     *
     * @param int $paidCents Amount charged by the payment being refunded, as the shop knows it
     * @throws InvalidArgumentException When the amount is not refundable or the transaction can't be read
     */
    public function refund(string $tid, int $amountCents, int $paidCents, int $alreadyRefundedCents, string $reason = ''): ApiResult
    {
        if ($tid === '') {
            throw new InvalidArgumentException('No EasyTransac transaction on this order');
        }
        $current = $this->gateway->status($tid);
        if ($current === null) {
            throw new InvalidArgumentException('The EasyTransac transaction could not be read, try again later');
        }
        if (!in_array($current->status, ['captured', 'refunded'], true)) {
            throw new InvalidArgumentException('The EasyTransac transaction is ' . $current->status . ': nothing to refund');
        }
        // Amount is left out of the answer for some accounts: the shop's figure is then the only one.
        $charged = $current->amountCents !== null ? min($paidCents, $current->amountCents) : $paidCents;
        $refundable = $charged - max($alreadyRefundedCents, (int) $current->refundCents);
        if ($amountCents <= 0 || $amountCents > $refundable) {
            throw new InvalidArgumentException(
                'Refundable amount: ' . Money::toDecimal(max(0, $refundable)) . ', asked: ' . Money::toDecimal(max(0, $amountCents))
            );
        }

        // Never retried on a transport error: the refund may have been made, the notification will tell.
        return $this->gateway->refund($tid, $amountCents, $reason);
    }
}
