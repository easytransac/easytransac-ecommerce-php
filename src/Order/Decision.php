<?php

namespace EasyTransac\Commerce\Order;

/**
 * What a module must do with an order after a trusted event. Every decision carries an idempotency key:
 * a module applies a given key only once.
 */
final class Decision
{
    public const NOTHING = 'nothing';
    public const MARK_PENDING = 'mark_pending';
    public const MARK_PAID = 'mark_paid';
    public const MARK_FAILED = 'mark_failed';
    /** Money was taken but does not match the order: hold the order for a human, never ship it */
    public const REVIEW = 'review';
    public const RECORD_REFUND = 'record_refund';
    public const RECURRING_PAID = 'recurring_paid';
    public const RECURRING_FAILED = 'recurring_failed';
    /** Information to keep on the order (chargeback...) without changing its state */
    public const NOTE = 'note';

    /** @var string */
    public $action;
    /** @var string */
    public $reason;
    /** @var string */
    public $idempotencyKey;
    /** @var int|null */
    public $amountCents;
    /** @var string|null */
    public $tid;
    /** @var bool The order had been cancelled or had failed before this payment */
    public $revived = false;

    public function __construct(string $action, string $reason, string $idempotencyKey, ?int $amountCents = null, ?string $tid = null)
    {
        $this->action = $action;
        $this->reason = $reason;
        $this->idempotencyKey = $idempotencyKey;
        $this->amountCents = $amountCents;
        $this->tid = $tid;
    }

    public function changesOrder(): bool
    {
        return $this->action !== self::NOTHING;
    }
}
