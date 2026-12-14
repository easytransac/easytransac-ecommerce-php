<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Commerce\Api\Gateway;
use EasyTransac\Commerce\Api\Settings;
use EasyTransac\Commerce\Notification\Event;
use EasyTransac\Commerce\Notification\NotificationReader;
use EasyTransac\Commerce\Order\Decision;
use EasyTransac\Commerce\Order\EventProcessor;
use EasyTransac\Commerce\Order\OrderState;
use EasyTransac\Commerce\Order\OrderView;
use EasyTransac\Commerce\Order\ReturnHandler;
use EasyTransac\Core\Services;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ProcessingTest extends TestCase
{
    private const KEY = 'card-key';
    private const TX = ['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'captured', 'Amount' => '12.34', 'Currency' => 'EUR'];

    /** @var FakeStore */
    private $store;

    protected function setUp(): void
    {
        $this->store = new FakeStore();
        $this->store->orders['42'] = new OrderView('42', OrderState::AWAITING, 1234, 'EUR');
    }

    protected function tearDown(): void
    {
        Services::getInstance()->removeCaller();
    }

    public function testSameNotificationIsAppliedOnce()
    {
        $processor = new EventProcessor($this->store);
        $processor->process(Event::fromArray(self::TX));
        $this->store->orders['42']->state = OrderState::AWAITING; // even if the platform state was not saved
        $processor->process(Event::fromArray(self::TX));
        $this->assertCount(1, $this->store->applied);
    }

    public function testUnknownOrder()
    {
        $d = (new EventProcessor($this->store))->process(Event::fromArray(['OrderId' => '99'] + self::TX));
        $this->assertSame(Decision::NOTHING, $d->action);
        $this->assertSame([], $this->store->applied);
    }

    public function testLockedOrderAsksForARetry()
    {
        $this->store->locked = true;
        $this->expectException(RuntimeException::class);
        (new EventProcessor($this->store))->process(Event::fromArray(self::TX));
    }

    public function testRefundNotificationReadsTheRefundedTotal()
    {
        $order = $this->store->orders['42'];
        $order->state = OrderState::PAID;
        $order->paymentTid = 'T1';
        $order->refundedCents = 200;
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Status' => 'refunded', 'AmountRefund' => '5.00'] + self::TX, self::KEY)], $calls);

        $refund = Event::fromArray(['NotificationType' => 'refund', 'Tid' => 'T1', 'OrderId' => '42', 'Status' => 'refunded', 'AmountRefund' => '3.00', 'CountRefund' => '2']);
        $d = (new EventProcessor($this->store))->process($refund, new Gateway(self::KEY, new Settings()));

        $this->assertSame(Decision::RECORD_REFUND, $d->action);
        $this->assertSame(300, $d->amountCents);
        $this->assertStringEndsWith('/payment/status', $calls[0]['url']);
    }

    public function testForgedReturnChangesNothing()
    {
        $calls = [];
        Fixtures::fakeCaller([], $calls);
        $handler = $this->returnHandler();

        $this->assertNull($handler->handle(self::TX + ['Signature' => 'forged'], '', [], $this->gatewayFor()));
        $this->assertSame([], $calls);
        $this->assertSame([], $this->store->applied);
    }

    public function testAuthenticReturnIsConfirmedByTheApi()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(self::TX, self::KEY)], $calls);

        $ref = $this->returnHandler()->handle(Fixtures::signedPost(self::TX, self::KEY), '', [], $this->gatewayFor());

        $this->assertSame('42', $ref);
        $this->assertSame(Decision::MARK_PAID, $this->store->applied[0]->action);
        $this->assertSame('T1', $calls[0]['args']['Tid']);
    }

    public function testReplayedSuccessfulReturnDoesNotPayWhenTheApiSaysOtherwise()
    {
        // A signed "captured" return replayed while the transaction is actually failed.
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Status' => 'failed'] + self::TX, self::KEY)], $calls);

        $this->returnHandler()->handle(Fixtures::signedPost(self::TX, self::KEY), '', [], $this->gatewayFor());

        $this->assertSame(Decision::MARK_FAILED, $this->store->applied[0]->action);
    }

    public function testReturnSurvivesAnApiOutage()
    {
        $calls = [];
        Fixtures::fakeCaller([], $calls);

        $ref = $this->returnHandler()->handle(Fixtures::signedPost(self::TX, self::KEY), '', [], $this->gatewayFor());

        $this->assertSame('42', $ref);
        $this->assertSame([], $this->store->applied);
    }

    private function returnHandler(): ReturnHandler
    {
        return new ReturnHandler(new NotificationReader(['card' => self::KEY]), new EventProcessor($this->store));
    }

    private function gatewayFor(): callable
    {
        return function (string $name) {
            return $name === 'card' ? new Gateway(self::KEY, new Settings()) : null;
        };
    }
}
