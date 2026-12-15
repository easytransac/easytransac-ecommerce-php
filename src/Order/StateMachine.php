<?php

namespace EasyTransac\Commerce\Order;

use EasyTransac\Commerce\Notification\Event;
use EasyTransac\Commerce\Support\Money;

/**
 * Decides what a trusted event does to an order. Rules:
 * - an order is paid only by a captured transaction of the expected amount and currency;
 * - a settled order never goes back to pending or failed (late, duplicate or replayed events);
 * - a second successful payment on the same order is held for review, never silently absorbed;
 * - refunds are recorded from the refunded total of the transaction, so each euro is counted once
 *   whichever notification reports it first.
 */
final class StateMachine
{
    public function decide(OrderView $order, Event $event): Decision
    {
        if ($event->orderReference !== '' && $event->orderReference !== $order->reference) {
            return $this->nothing('order reference mismatch', $event);
        }

        switch ($event->type) {
            case Event::TRANSACTION:
                return $event->isRecurringCharge()
                    ? $this->recurring($order, $event)
                    : $this->transaction($order, $event);
            case Event::REFUND:
                // Carries only the last refund: the processor re-reads the transaction for the refunded total.
                return $this->nothing('refund notification resolved through the transaction status', $event);
            case Event::CHARGEBACK:
                return new Decision(
                    Decision::NOTE,
                    'Chargeback ' . $event->status,
                    $this->key($event, 'chargeback'),
                    $event->amountCents,
                    $event->tid
                );
            default:
                return $this->nothing('notification type ' . $event->type . ' ignored', $event);
        }
    }

    private function transaction(OrderView $order, Event $event): Decision
    {
        $settled = OrderState::isSettled($order->state);
        $sameTid = $order->paymentTid !== null && $order->paymentTid === $event->tid;

        if ($settled && !$sameTid) {
            if ($event->status === 'captured') {
                return new Decision(
                    Decision::REVIEW,
                    'Second successful payment ' . $event->tid . ' on an order already paid by ' . $order->paymentTid
                        . ': refund one of them',
                    $this->key($event),
                    $event->amountCents,
                    $event->tid
                );
            }

            return $this->nothing('event of another transaction on a settled order', $event);
        }

        switch ($event->status) {
            case 'captured':
                if ($settled) {
                    return $this->nothing('already paid', $event);
                }

                return $this->capture($order, $event);
            case 'refunded':
                // Also on an order cancelled or in error since its payment: the money went back all the same.
                if ((!$settled && !$sameTid) || $event->refundCents === null) {
                    return $this->nothing('refund status without a settled order', $event);
                }
                $delta = $event->refundCents - $order->refundedCents;
                if ($delta <= 0) {
                    return $this->nothing('refund already recorded', $event);
                }

                return new Decision(
                    Decision::RECORD_REFUND,
                    'Refunded ' . Money::toDecimal($delta),
                    $event->tid . ':refunded-total:' . $event->refundCents,
                    $delta,
                    $event->tid
                );
            case 'pending':
            case 'authorized':
                if ($settled || $order->state !== OrderState::AWAITING) {
                    return $this->nothing('pending event ignored in state ' . $order->state, $event);
                }

                return new Decision(Decision::MARK_PENDING, 'Payment ' . $event->status, $this->key($event), null, $event->tid);
            case 'failed':
                if ($settled && $sameTid) {
                    // A SEPA debit rejected after collection.
                    return new Decision(Decision::REVIEW, 'Payment reversed after it was settled', $this->key($event), $event->amountCents, $event->tid);
                }
                if ($settled || !in_array($order->state, [OrderState::AWAITING, OrderState::PENDING], true)) {
                    return $this->nothing('failure ignored in state ' . $order->state, $event);
                }
                if ($order->paymentTid !== null && !$sameTid) {
                    return $this->nothing('failure of an older attempt', $event);
                }

                return new Decision(
                    Decision::MARK_FAILED,
                    'Payment failed' . ($event->message ? ': ' . $event->message : ''),
                    $this->key($event),
                    null,
                    $event->tid
                );
            default:
                return $this->nothing('status ' . $event->status . ' ignored', $event);
        }
    }

    private function capture(OrderView $order, Event $event): Decision
    {
        // The API always gives the currency of the account that took the payment.
        if ($event->currency !== $order->currency) {
            return new Decision(
                Decision::REVIEW,
                'Paid in ' . ($event->currency ?? '?') . ' but the order is in ' . $order->currency,
                $this->key($event),
                $event->amountCents,
                $event->tid
            );
        }
        if ($event->amountCents !== $order->expectedChargeCents) {
            return new Decision(
                Decision::REVIEW,
                'Paid ' . ($event->amountCents === null ? '?' : Money::toDecimal($event->amountCents))
                    . ' but ' . Money::toDecimal($order->expectedChargeCents) . ' was expected',
                $this->key($event),
                $event->amountCents,
                $event->tid
            );
        }

        $decision = new Decision(Decision::MARK_PAID, 'Payment captured', $this->key($event), $event->amountCents, $event->tid);
        $decision->revived = in_array($order->state, [OrderState::FAILED, OrderState::CANCELLED], true);

        return $decision;
    }

    private function recurring(OrderView $order, Event $event): Decision
    {
        if ($order->paymentTid === null || $order->paymentTid !== $event->originalPaymentTid) {
            return $this->nothing('recurring charge of an unknown plan', $event);
        }
        if ($event->status === 'captured') {
            return new Decision(Decision::RECURRING_PAID, 'Recurring payment captured', $this->key($event), $event->amountCents, $event->tid);
        }
        if ($event->status === 'failed') {
            return new Decision(Decision::RECURRING_FAILED, 'Recurring payment failed', $this->key($event), $event->amountCents, $event->tid);
        }

        return $this->nothing('recurring status ' . $event->status . ' ignored', $event);
    }

    private function key(Event $event, string $suffix = ''): string
    {
        return $event->tid . ':' . $event->status . ($suffix !== '' ? ':' . $suffix : '');
    }

    private function nothing(string $reason, Event $event): Decision
    {
        return new Decision(Decision::NOTHING, $reason, $this->key($event));
    }
}
