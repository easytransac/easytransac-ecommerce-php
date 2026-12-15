<?php

namespace EasyTransac\Commerce\Notification;

use EasyTransac\Commerce\Support\Money;

/**
 * A transaction state that comes from a trusted source: a notification whose signature was checked,
 * or a server-to-server API response.
 */
final class Event
{
    public const TRANSACTION = 'transaction';
    public const REFUND = 'refund';
    public const CHARGEBACK = 'chargeback';
    public const PAGE = 'page';

    /** @var string */
    public $type;
    /** @var string */
    public $status;
    /** @var string */
    public $tid;
    /** @var string */
    public $orderReference;
    /** @var int|null */
    public $amountCents;
    /** @var string|null */
    public $currency;
    /** @var string */
    public $operationType;
    /** @var int|null Refund notification: amount of the last refund; transaction: total refunded */
    public $refundCents;
    /** @var int|null */
    public $refundCount;
    /** @var string|null Tid of the first payment of an installment plan or a rebill */
    public $originalPaymentTid;
    /** @var string|null */
    public $clientId;
    /** @var string|null */
    public $alias;
    /** @var string|null */
    public $message;
    /** @var string|null */
    public $requestId;
    /** @var string|null Key name ("card", "sepa"...) whose signature matched, for notifications */
    public $keyName;
    /** @var bool Version 1 notification: its signature does not cover field names, only an API read can be trusted */
    public $needsConfirmation = false;
    /** @var array */
    public $raw = [];

    /**
     * @param array $data Flat API fields (Notification::toArray() merged with getResponseFields(), or a response)
     */
    public static function fromArray(array $data, ?string $keyName = null): self
    {
        $get = static function (string $key) use ($data) {
            foreach ($data as $name => $value) {
                if (strcasecmp((string) $name, $key) === 0) {
                    return is_scalar($value) ? trim((string) $value) : $value;
                }
            }

            return null;
        };
        $cents = static function ($value): ?int {
            if ($value === null || $value === '' || is_array($value)) {
                return null;
            }
            try {
                return Money::toCents((string) $value);
            } catch (\InvalidArgumentException $e) {
                return null;
            }
        };

        $event = new self();
        $event->type = strtolower((string) ($get('NotificationType') ?: self::TRANSACTION));
        $event->status = strtolower((string) $get('Status'));
        $event->tid = (string) $get('Tid');
        $event->orderReference = (string) $get('OrderId');
        $event->amountCents = $cents($get('Amount'));
        $event->currency = $get('Currency') ? strtoupper((string) $get('Currency')) : null;
        $event->operationType = strtolower((string) ($get('OperationType') ?: 'payment'));
        $event->refundCents = $cents($get('AmountRefund'));
        $event->refundCount = $get('CountRefund') !== null && $get('CountRefund') !== '' ? (int) $get('CountRefund') : null;
        $event->originalPaymentTid = $get('OriginalPaymentTid') ?: null;
        $client = $get('Client');
        $event->clientId = is_array($client) ? ($client['Id'] ?? null) : null;
        $event->alias = $get('Alias') ?: null;
        $event->message = $get('Message') ?: ($get('Error') ?: null);
        $event->requestId = $get('RequestId') ?: null;
        $event->keyName = $keyName;
        $event->raw = $data;

        return $event;
    }

    /**
     * A later charge of an installment plan or a rebill, not the payment that created the order.
     */
    public function isRecurringCharge(): bool
    {
        return $this->originalPaymentTid !== null && $this->originalPaymentTid !== $this->tid;
    }
}
