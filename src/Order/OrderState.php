<?php

namespace EasyTransac\Commerce\Order;

/**
 * Platform-neutral payment state of a shop order, mapped by each module from its own statuses.
 */
final class OrderState
{
    /** Created, no payment attempt known yet */
    public const AWAITING = 'awaiting';
    /** Payment in progress (3DS, SEPA debit being collected) */
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const REFUNDED = 'refunded';

    public static function isSettled(string $state): bool
    {
        return in_array($state, [self::PAID, self::REFUNDED], true);
    }
}
