<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Commerce\Notification\Event;
use EasyTransac\Commerce\Order\Decision;
use EasyTransac\Commerce\Order\OrderState;
use EasyTransac\Commerce\Order\OrderView;
use EasyTransac\Commerce\Order\StateMachine;
use PHPUnit\Framework\TestCase;

class StateMachineTest extends TestCase
{
    private function event(array $fields): Event
    {
        return Event::fromArray($fields + ['Tid' => 'T1', 'OrderId' => '42', 'Amount' => '12.34', 'Currency' => 'EUR']);
    }

    private function order(string $state, ?string $tid = null, int $refunded = 0): OrderView
    {
        $order = new OrderView('42', $state, 1234, 'EUR', $tid);
        $order->refundedCents = $refunded;

        return $order;
    }

    private function decide(OrderView $order, array $fields): Decision
    {
        return (new StateMachine())->decide($order, $this->event($fields));
    }

    public function testCaptureOfTheExpectedAmountPaysTheOrder()
    {
        $d = $this->decide($this->order(OrderState::AWAITING), ['Status' => 'captured']);
        $this->assertSame(Decision::MARK_PAID, $d->action);
        $this->assertSame('T1', $d->tid);
        $this->assertFalse($d->revived);
    }

    public function testWrongAmountIsHeldForReview()
    {
        $d = $this->decide($this->order(OrderState::AWAITING), ['Status' => 'captured', 'Amount' => '0.10']);
        $this->assertSame(Decision::REVIEW, $d->action);
    }

    public function testMissingAmountIsHeldForReview()
    {
        $d = (new StateMachine())->decide($this->order(OrderState::AWAITING), Event::fromArray(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'captured']));
        $this->assertSame(Decision::REVIEW, $d->action);
    }

    public function testRefundOfTheOrderPaymentIsRecordedOnACancelledOrder()
    {
        $d = $this->decide($this->order(OrderState::CANCELLED, 'T1'), ['Status' => 'refunded', 'AmountRefund' => '12.34']);
        $this->assertSame(Decision::RECORD_REFUND, $d->action);
        $this->assertSame(1234, $d->amountCents);

        $d = $this->decide($this->order(OrderState::CANCELLED, 'T0'), ['Status' => 'refunded', 'AmountRefund' => '12.34']);
        $this->assertSame(Decision::NOTHING, $d->action);
    }

    public function testMissingCurrencyIsHeldForReview()
    {
        $d = (new StateMachine())->decide($this->order(OrderState::AWAITING), Event::fromArray(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'captured', 'Amount' => '12.34']));
        $this->assertSame(Decision::REVIEW, $d->action);
    }

    public function testOtherCurrencyIsHeldForReview()
    {
        $d = $this->decide($this->order(OrderState::AWAITING), ['Status' => 'captured', 'Currency' => 'USD']);
        $this->assertSame(Decision::REVIEW, $d->action);
    }

    public function testOtherOrderReferenceChangesNothing()
    {
        $d = $this->decide($this->order(OrderState::AWAITING), ['Status' => 'captured', 'OrderId' => '43']);
        $this->assertSame(Decision::NOTHING, $d->action);
    }

    /**
     * @dataProvider lateStatuses
     */
    public function testPaidOrderNeverGoesBack(string $status)
    {
        $d = $this->decide($this->order(OrderState::PAID, 'T1'), ['Status' => $status]);
        $this->assertSame(Decision::NOTHING, $d->action);
    }

    public function lateStatuses(): array
    {
        return [['pending'], ['authorized'], ['captured']];
    }

    public function testSecondSuccessfulPaymentIsHeldForReview()
    {
        $d = $this->decide($this->order(OrderState::PAID, 'T0'), ['Status' => 'captured']);
        $this->assertSame(Decision::REVIEW, $d->action);
        $this->assertStringContainsString('T0', $d->reason);
    }

    public function testFailureOfAnotherAttemptOnPaidOrderChangesNothing()
    {
        $this->assertSame(Decision::NOTHING, $this->decide($this->order(OrderState::PAID, 'T0'), ['Status' => 'failed'])->action);
    }

    public function testPendingThenFailed()
    {
        $this->assertSame(Decision::MARK_PENDING, $this->decide($this->order(OrderState::AWAITING), ['Status' => 'pending'])->action);
        $this->assertSame(Decision::MARK_FAILED, $this->decide($this->order(OrderState::PENDING, 'T1'), ['Status' => 'failed'])->action);
    }

    public function testFailureOfAnOlderAttemptDoesNotFailTheNewOne()
    {
        $d = $this->decide($this->order(OrderState::PENDING, 'T2'), ['Status' => 'failed']);
        $this->assertSame(Decision::NOTHING, $d->action);
    }

    public function testCancelledOrderPaidLateIsRevived()
    {
        $d = $this->decide($this->order(OrderState::CANCELLED), ['Status' => 'captured']);
        $this->assertSame(Decision::MARK_PAID, $d->action);
        $this->assertTrue($d->revived);
    }

    public function testCancelledOrderIsNotFailed()
    {
        $this->assertSame(Decision::NOTHING, $this->decide($this->order(OrderState::CANCELLED), ['Status' => 'failed'])->action);
    }

    public function testRefundRecordsOnlyTheNewPart()
    {
        $d = $this->decide($this->order(OrderState::PAID, 'T1', 300), ['Status' => 'refunded', 'AmountRefund' => '5.00']);
        $this->assertSame(Decision::RECORD_REFUND, $d->action);
        $this->assertSame(200, $d->amountCents);

        $again = $this->decide($this->order(OrderState::PAID, 'T1', 500), ['Status' => 'refunded', 'AmountRefund' => '5.00']);
        $this->assertSame(Decision::NOTHING, $again->action);
    }

    public function testRefundNotificationIsResolvedThroughTheTransaction()
    {
        $d = $this->decide($this->order(OrderState::PAID, 'T1'), ['NotificationType' => 'refund', 'Status' => 'refunded', 'AmountRefund' => '1.00']);
        $this->assertSame(Decision::NOTHING, $d->action);
    }

    public function testRecurringCharges()
    {
        $paid = $this->decide($this->order(OrderState::PAID, 'T1'), ['Tid' => 'T9', 'OriginalPaymentTid' => 'T1', 'Status' => 'captured', 'Amount' => '9.90']);
        $this->assertSame(Decision::RECURRING_PAID, $paid->action);
        $this->assertSame(990, $paid->amountCents);

        $failed = $this->decide($this->order(OrderState::PAID, 'T1'), ['Tid' => 'T9', 'OriginalPaymentTid' => 'T1', 'Status' => 'failed']);
        $this->assertSame(Decision::RECURRING_FAILED, $failed->action);

        $unknown = $this->decide($this->order(OrderState::PAID, 'T1'), ['Tid' => 'T9', 'OriginalPaymentTid' => 'T5', 'Status' => 'captured']);
        $this->assertSame(Decision::NOTHING, $unknown->action);
    }

    public function testFirstPaymentOfAPlanIsNotARecurringCharge()
    {
        $d = $this->decide($this->order(OrderState::AWAITING), ['OriginalPaymentTid' => 'T1', 'Status' => 'captured']);
        $this->assertSame(Decision::MARK_PAID, $d->action);
    }

    public function testChargebackIsANote()
    {
        $d = $this->decide($this->order(OrderState::PAID, 'T1'), ['NotificationType' => 'chargeback', 'Status' => 'challenged']);
        $this->assertSame(Decision::NOTE, $d->action);
    }

    public function testPageNotificationIsIgnored()
    {
        $d = $this->decide($this->order(OrderState::AWAITING), ['NotificationType' => 'page', 'Status' => 'expired']);
        $this->assertSame(Decision::NOTHING, $d->action);
    }

    public function testIdempotencyKeysDifferByStatus()
    {
        $a = $this->decide($this->order(OrderState::AWAITING), ['Status' => 'pending']);
        $b = $this->decide($this->order(OrderState::PENDING, 'T1'), ['Status' => 'captured']);
        $this->assertNotSame($a->idempotencyKey, $b->idempotencyKey);
    }

    public function testRefundedTotalGivenToTheConstructorIsCountedOnce()
    {
        $order = new OrderView('42', OrderState::PAID, 1234, 'EUR', 'T1', 234);
        $event = Event::fromArray(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'refunded', 'Amount' => '12.34', 'AmountRefund' => '12.34', 'Currency' => 'EUR']);
        $decision = (new StateMachine())->decide($order, $event);

        $this->assertSame(Decision::RECORD_REFUND, $decision->action);
        $this->assertSame(1000, $decision->amountCents);
    }

    public function testFailureOfThePaymentThatSettledTheOrderIsHeldForReview()
    {
        $d = $this->decide($this->order(OrderState::PAID, 'T1'), ['Status' => 'failed']);
        $this->assertSame(Decision::REVIEW, $d->action);
    }

    public function testLateFailureOfAnOlderAttemptIsIgnored()
    {
        $d = $this->decide($this->order(OrderState::AWAITING, 'T2'), ['Status' => 'failed']);
        $this->assertSame(Decision::NOTHING, $d->action);
    }
}
