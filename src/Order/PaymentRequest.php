<?php

namespace EasyTransac\Commerce\Order;

use InvalidArgumentException;

/**
 * Everything needed to ask the API for a payment of one shop order.
 */
final class PaymentRequest
{
    public const CARD = 'payment';
    public const SEPA = 'debit';
    public const PAY_BY_BANK = 'paybybank';

    /** @var string */
    public $orderReference;
    /** @var int */
    public $amountCents;
    /** @var string */
    public $currency;
    /** @var string */
    public $operationType = self::CARD;
    /** @var Plan */
    public $plan;
    /** @var Customer */
    public $customer;
    /** @var string */
    public $clientIp;
    /** @var string API language code (FRE, ENG...) */
    public $language = 'FRE';
    /** @var string */
    public $returnUrl;
    /** @var string|null */
    public $cancelUrl;
    /** @var string|null */
    public $description;
    /** @var string|null EasyTransac ClientId of the logged-in shop customer (saved cards) */
    public $clientId;
    /** @var bool Offer to save the card for one-click payments */
    public $saveCard = false;
    /** @var string|null */
    public $userAgent;

    public function __construct(
        string $orderReference,
        int $amountCents,
        string $currency,
        Customer $customer,
        string $clientIp,
        string $returnUrl
    ) {
        if ($orderReference === '' || $amountCents <= 0) {
            throw new InvalidArgumentException('An order reference and a positive amount are required');
        }
        $this->orderReference = $orderReference;
        $this->amountCents = $amountCents;
        $this->currency = strtoupper($currency);
        $this->customer = $customer;
        $this->clientIp = $clientIp;
        $this->returnUrl = $returnUrl;
        $this->plan = Plan::single();
    }

    /**
     * Amount the API is expected to charge first, used to check the notification.
     */
    public function expectedFirstChargeCents(): int
    {
        return $this->plan->firstChargeCents($this->amountCents);
    }
}
