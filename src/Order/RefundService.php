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
     * @param int $paidCents Amount actually charged by the payment being refunded
     * @throws InvalidArgumentException When the amount is not refundable
     */
    public function refund(string $tid, int $amountCents, int $paidCents, int $alreadyRefundedCents, string $reason = ''): ApiResult
    {
        if ($tid === '') {
            throw new InvalidArgumentException('No EasyTransac transaction on this order');
        }
        $refundable = $paidCents - $alreadyRefundedCents;
        if ($amountCents <= 0 || $amountCents > $refundable) {
            throw new InvalidArgumentException(
                'Refundable amount: ' . Money::toDecimal(max(0, $refundable)) . ', asked: ' . Money::toDecimal(max(0, $amountCents))
            );
        }

        // Never retried on a transport error: the refund may have been made, the notification will tell.
        return $this->gateway->refund($tid, $amountCents, $reason);
    }
}
