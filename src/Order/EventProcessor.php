<?php

namespace EasyTransac\Commerce\Order;

use EasyTransac\Commerce\Api\Gateway;
use EasyTransac\Commerce\Notification\Event;
use RuntimeException;

/**
 * Applies a trusted event to its order, once, under a lock.
 */
final class EventProcessor
{
    /** @var OrderStore */
    private $store;
    /** @var StateMachine */
    private $machine;

    public function __construct(OrderStore $store, ?StateMachine $machine = null)
    {
        $this->store = $store;
        $this->machine = $machine ?: new StateMachine();
    }

    /**
     * @param Gateway|null $gateway Re-reads the transaction of a version 1 notification, whose content can't be
     *                              trusted, and of a refund notification, which only reports the last refund
     * @throws RuntimeException When the order is locked by another request or the transaction can't be read:
     *                          answer with an error so that the notification is sent again
     */
    public function process(Event $event, ?Gateway $gateway = null): Decision
    {
        if ($event->needsConfirmation || $event->type === Event::REFUND) {
            if ($event->tid === '') {
                return new Decision(Decision::NOTHING, 'notification without transaction', ':' . $event->status);
            }
            $current = $gateway !== null ? $gateway->status($event->tid) : null;
            if ($current === null) {
                throw new RuntimeException('Transaction ' . $event->tid . ' could not be read from the API');
            }
            $current->keyName = $current->keyName ?? $event->keyName;
            $event = $current;
        }

        if ($event->orderReference === '') {
            return new Decision(Decision::NOTHING, 'no order reference', $event->tid . ':' . $event->status);
        }
        if (!$this->store->lock($event->orderReference)) {
            throw new RuntimeException('Order ' . $event->orderReference . ' is being processed');
        }

        try {
            $order = $this->store->find($event->orderReference);
            if ($order === null) {
                return new Decision(Decision::NOTHING, 'unknown order', $event->tid . ':' . $event->status);
            }

            $decision = $this->machine->decide($order, $event);
            if ($decision->changesOrder() && !$this->store->wasApplied($order->reference, $decision->idempotencyKey)) {
                $this->store->apply($order, $decision, $event);
            }

            return $decision;
        } finally {
            $this->store->unlock($event->orderReference);
        }
    }
}
