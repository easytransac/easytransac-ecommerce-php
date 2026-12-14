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
     * @param Gateway|null $gateway Used to re-read the transaction when the event does not carry its full state
     *                              (refund notifications only report the last refund)
     * @throws RuntimeException When the order is locked by another request: answer with an error so that
     *                          the notification is sent again
     */
    public function process(Event $event, ?Gateway $gateway = null): Decision
    {
        if ($event->type === Event::REFUND && $gateway !== null && $event->tid !== '') {
            $current = $gateway->status($event->tid);
            if ($current !== null) {
                $event = $current;
            }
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
