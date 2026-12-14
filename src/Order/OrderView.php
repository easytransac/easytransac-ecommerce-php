<?php

namespace EasyTransac\Commerce\Order;

/**
 * What the state machine needs to know about a shop order.
 */
final class OrderView
{
    /** @var string */
    public $reference;
    /** @var string One of OrderState */
    public $state;
    /** @var int Amount of the first charge the API must report */
    public $expectedChargeCents;
    /** @var string */
    public $currency;
    /** @var string|null Tid of the payment that settled the order */
    public $paymentTid;
    /** @var int Total already refunded, in cents */
    public $refundedCents = 0;

    public function __construct(string $reference, string $state, int $expectedChargeCents, string $currency, ?string $paymentTid = null, int $refundedCents = 0)
    {
        $this->refundedCents = $refundedCents;
        $this->reference = $reference;
        $this->state = $state;
        $this->expectedChargeCents = $expectedChargeCents;
        $this->currency = strtoupper($currency);
        $this->paymentTid = $paymentTid !== '' ? $paymentTid : null;
    }
}
