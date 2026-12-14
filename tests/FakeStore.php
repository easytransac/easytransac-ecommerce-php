<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Commerce\Notification\Event;
use EasyTransac\Commerce\Order\Decision;
use EasyTransac\Commerce\Order\OrderState;
use EasyTransac\Commerce\Order\OrderStore;
use EasyTransac\Commerce\Order\OrderView;

final class FakeStore implements OrderStore
{
    /** @var OrderView[] */
    public $orders = [];
    /** @var Decision[] */
    public $applied = [];
    /** @var array */
    public $keys = [];
    /** @var bool */
    public $locked = false;

    public function find(string $reference): ?OrderView
    {
        return $this->orders[$reference] ?? null;
    }

    public function lock(string $reference): bool
    {
        return !$this->locked;
    }

    public function unlock(string $reference): void
    {
    }

    public function wasApplied(string $reference, string $idempotencyKey): bool
    {
        return isset($this->keys[$reference][$idempotencyKey]);
    }

    public function apply(OrderView $order, Decision $decision, Event $event): void
    {
        $this->applied[] = $decision;
        $this->keys[$order->reference][$decision->idempotencyKey] = true;
        if ($decision->action === Decision::MARK_PAID) {
            $order->state = OrderState::PAID;
            $order->paymentTid = $decision->tid;
        } elseif ($decision->action === Decision::RECORD_REFUND) {
            $order->refundedCents += $decision->amountCents;
        }
    }
}
