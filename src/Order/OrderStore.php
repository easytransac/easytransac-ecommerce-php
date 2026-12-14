<?php

namespace EasyTransac\Commerce\Order;

use EasyTransac\Commerce\Notification\Event;

/**
 * Implemented by each module on top of its platform's order API.
 */
interface OrderStore
{
    /**
     * The order paid with this module for this reference, or null (unknown order, other payment method).
     */
    public function find(string $reference): ?OrderView;

    /**
     * Serializes the handling of one order (return page and notification can arrive together).
     * Returns false when the lock could not be taken.
     */
    public function lock(string $reference): bool;

    public function unlock(string $reference): void;

    public function wasApplied(string $reference, string $idempotencyKey): bool;

    /**
     * Applies the decision to the order (status, note, refund record...) and remembers its idempotency key.
     */
    public function apply(OrderView $order, Decision $decision, Event $event): void;
}
