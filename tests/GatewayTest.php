<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Commerce\Api\Gateway;
use EasyTransac\Commerce\Api\Settings;
use EasyTransac\Commerce\Order\Customer;
use EasyTransac\Commerce\Order\PaymentRequest;
use EasyTransac\Commerce\Order\Plan;
use EasyTransac\Commerce\Order\RefundService;
use EasyTransac\Core\Services;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GatewayTest extends TestCase
{
    private const KEY = 'card-key';

    protected function tearDown(): void
    {
        Services::getInstance()->removeCaller();
    }

    private function request(): PaymentRequest
    {
        $customer = new Customer([
            'email' => 'jane@doe.test', 'firstname' => 'Jane', 'lastname' => 'Doe', 'address' => '1 rue de la Paix',
            'zipCode' => '75002', 'city' => 'Paris', 'country' => 'FR', 'phone' => '+33 6 12 34 56 78', 'company' => '',
        ]);
        $request = new PaymentRequest('42', 12345, 'eur', $customer, '203.0.113.5', 'https://shop.test/return');
        $request->cancelUrl = 'https://shop.test/cancel';
        $request->language = 'ENG';
        $request->description = 'Order 42';

        return $request;
    }

    private function sent(array $calls): array
    {
        $args = $calls[0]['args'];
        unset($args['Signature'], $args['Version']);
        ksort($args);

        return $args;
    }

    public function testPaymentPageBody()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['PageUrl' => 'https://pay.test/p/1', 'RequestId' => 'R1'], self::KEY)], $calls);

        $result = (new Gateway(self::KEY, new Settings(Settings::SANDBOX)))->createPaymentPage($this->request());

        $this->assertTrue($result->success);
        $this->assertSame('https://pay.test/p/1', $result->get('PageUrl'));
        $this->assertStringStartsWith('https://sandbox.easytransac.com/api/payment/page', $calls[0]['url']);
        $this->assertSame([
            'Address' => '1 rue de la Paix', 'Amount' => '12345', 'CallingCode' => '33', 'CancelUrl' => 'https://shop.test/cancel', 'City' => 'Paris',
            'ClientIP' => '203.0.113.5', 'Country' => 'FRA', 'Description' => 'Order 42', 'Email' => 'jane@doe.test',
            'Firstname' => 'Jane', 'Language' => 'ENG', 'Lastname' => 'Doe', 'OperationType' => 'payment', 'OrderId' => '42',
            'Phone' => '612345678', 'ReturnMethod' => 'POST', 'ReturnUrl' => 'https://shop.test/return',
            'SaveCard' => 'no', 'SendEmail' => 'no', 'ZipCode' => '75002',
        ], array_map('strval', $this->sent($calls)));
    }

    public function testInstallmentsAndSavedCard()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['PageUrl' => 'u'], self::KEY)], $calls);
        $request = $this->request();
        $request->plan = Plan::installments(3);
        $request->saveCard = true;
        $request->clientId = 'C9';

        (new Gateway(self::KEY, new Settings()))->createPaymentPage($request);
        $sent = $this->sent($calls);

        $this->assertStringStartsWith('https://www.easytransac.com/api/payment/page', $calls[0]['url']);
        $this->assertSame('yes', $sent['MultiplePayments']);
        $this->assertSame('3', (string) $sent['MultiplePaymentsRepeat']);
        $this->assertSame('monthly', $sent['Recurrence']);
        $this->assertSame('yes', $sent['SaveCard']);
        $this->assertSame('C9', $sent['ClientId']);
        $this->assertArrayNotHasKey('DownPayment', $sent);
    }

    public function testUnknownClientIdIsDroppedOnce()
    {
        $calls = [];
        Fixtures::fakeCaller([
            json_encode(['Code' => 179, 'Error' => 'Invalid parameter ClientId']),
            Fixtures::apiResponse(['PageUrl' => 'https://pay.test/p/2'], self::KEY),
        ], $calls);
        $request = $this->request();
        $request->clientId = 'SANDBOX1';

        $result = (new Gateway(self::KEY, new Settings()))->createPaymentPage($request);

        $this->assertTrue($result->success);
        $this->assertCount(2, $calls);
        $this->assertSame('SANDBOX1', $calls[0]['args']['ClientId']);
        $this->assertArrayNotHasKey('ClientId', $calls[1]['args']);
        $this->assertSame('SANDBOX1', $request->clientId);
    }

    public function testOtherErrorsAreNotRetried()
    {
        $calls = [];
        Fixtures::fakeCaller([json_encode(['Code' => 183, 'Error' => 'Invalid parameter ReturnUrl'])], $calls);
        $request = $this->request();
        $request->clientId = 'C9';

        $result = (new Gateway(self::KEY, new Settings()))->createPaymentPage($request);

        $this->assertFalse($result->success);
        $this->assertSame('183', (string) $result->errorCode);
        $this->assertCount(1, $calls);
    }

    public function testUnknownClientIdInDropinSession()
    {
        $calls = [];
        Fixtures::fakeCaller([
            json_encode(['Code' => 179, 'Error' => 'Invalid parameter ClientId']),
            Fixtures::apiResponse(['Token' => 'T'], self::KEY),
        ], $calls);
        $request = $this->request();
        $request->clientId = 'SANDBOX1';

        $result = (new Gateway(self::KEY, new Settings()))->createDropinSession($request, ['card']);

        $this->assertTrue($result->success);
        $this->assertArrayNotHasKey('ClientId', $calls[1]['args']);
    }

    public function testSepaNeverSavesACard()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['PageUrl' => 'u'], self::KEY)], $calls);
        $request = $this->request();
        $request->operationType = PaymentRequest::SEPA;
        $request->saveCard = true;

        (new Gateway(self::KEY, new Settings()))->createPaymentPage($request);

        $this->assertSame('debit', $this->sent($calls)['OperationType']);
        $this->assertSame('no', $this->sent($calls)['SaveCard']);
    }

    public function testDropinSessionBody()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Token' => 'tok', 'RequestId' => 'R1'], self::KEY)], $calls);
        $request = $this->request();
        $request->plan = Plan::rebill('monthly', 500);

        $result = (new Gateway(self::KEY, new Settings()))->createDropinSession($request, ['card', 'applepay']);
        $sent = $this->sent($calls);

        $this->assertSame('tok', $result->get('Token'));
        $this->assertStringEndsWith('/dropin/session', $calls[0]['url']);
        $this->assertSame('card,applepay', $sent['Providers']);
        $this->assertSame('yes', $sent['Rebill']);
        $this->assertSame('500', (string) $sent['DownPayment']);
        $this->assertSame('FRA', $sent['Country']);
        $this->assertSame('jane@doe.test', $sent['Email']);
    }

    public function testOneClickBody()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Tid' => 'T1', 'Status' => 'pending', '3DSecureUrl' => 'https://3ds.test'], self::KEY)], $calls);
        $request = $this->request();
        $request->clientId = 'C9';

        $result = (new Gateway(self::KEY, new Settings()))->oneClick($request, 'ALIAS1', '123');
        $sent = $this->sent($calls);

        $this->assertSame('https://3ds.test', $result->get('3DSecureUrl'));
        $this->assertSame('ALIAS1', $sent['Alias']);
        $this->assertSame('C9', $sent['ClientId']);
        $this->assertSame('12345', (string) $sent['Amount']);
        $this->assertSame('POST', $sent['ReturnMethod']);
        $this->assertSame('123', (string) $sent['CardCVV']);
    }

    public function testApiRefusalIsNotATransportError()
    {
        $calls = [];
        Fixtures::fakeCaller([json_encode(['Code' => 153, 'Error' => 'Invalid amount'])], $calls);

        $result = (new Gateway(self::KEY, new Settings()))->createPaymentPage($this->request());

        $this->assertFalse($result->success);
        $this->assertFalse($result->transportError);
        $this->assertSame(153, (int) $result->errorCode);
    }

    public function testTimeoutIsATransportError()
    {
        $calls = [];
        Fixtures::fakeCaller([], $calls);

        $result = (new Gateway(self::KEY, new Settings()))->refund('T1', 100);

        $this->assertFalse($result->success);
        $this->assertTrue($result->transportError);
    }

    public function testForgedResponseIsRejected()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Tid' => 'T1', 'Status' => 'captured'], 'not-the-key')], $calls);

        $this->assertNull((new Gateway(self::KEY, new Settings()))->status('T1'));
    }

    public function testStatusOfRequest()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'captured', 'Amount' => '1.00'], self::KEY)], $calls);

        $event = (new Gateway(self::KEY, new Settings()))->statusOfRequest('R1');

        $this->assertSame('captured', $event->status);
        $this->assertSame('R1', $calls[0]['args']['RequestId']);
        $this->assertArrayNotHasKey('Tid', $calls[0]['args']);
    }

    public function testNoKeyNoCall()
    {
        $calls = [];
        Fixtures::fakeCaller([], $calls);

        $result = (new Gateway('', new Settings()))->createPaymentPage($this->request());

        $this->assertFalse($result->success);
        $this->assertSame([], $calls);
    }

    public function testSavedCards()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse([
            ['ClientId' => 'C9', 'Alias' => 'A1', 'CardNumber' => '497010XXXXXX0154', 'CardMonth' => '12', 'CardYear' => '2030', 'CardType' => 'VISA'],
        ], self::KEY)], $calls);

        $cards = (new Gateway(self::KEY, new Settings()))->savedCards('C9');

        $this->assertSame('A1', $cards[0]['alias'] ?? null);
        $this->assertSame([], (new Gateway(self::KEY, new Settings()))->savedCards(''));
    }

    public function testRefundBounds()
    {
        $calls = [];
        Fixtures::fakeCaller([
            Fixtures::apiResponse(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'refunded', 'Amount' => '12.34', 'AmountRefund' => '7.34'], self::KEY),
            Fixtures::apiResponse(['Tid' => 'T1', 'Status' => 'refunded'], self::KEY),
            Fixtures::apiResponse(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'refunded', 'Amount' => '12.34', 'AmountRefund' => '12.34'], self::KEY),
        ], $calls);
        $service = new RefundService(new Gateway(self::KEY, new Settings()));

        $this->assertTrue($service->refund('T1', 500, 1234, 734)->success);
        $this->assertStringEndsWith('/payment/status', $calls[0]['url']);
        $this->assertSame('500', (string) $calls[1]['args']['Amount']);

        $this->expectException(InvalidArgumentException::class);
        $service->refund('T1', 1, 1234, 0);
    }

    public function testRefundIsCappedByWhatTheApiCharged()
    {
        // The shop expected 150.00 but the payment, held for review, was 80.00, of which 30.00 is already refunded.
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'captured', 'Amount' => '80.00', 'AmountRefund' => '30.00'], self::KEY)], $calls);

        try {
            (new RefundService(new Gateway(self::KEY, new Settings())))->refund('T1', 6000, 15000, 0);
            $this->fail('Refund above the charged amount');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('50.00', $e->getMessage());
            $this->assertCount(1, $calls);
        }
    }

    public function testRefundWithoutAmountInTheAnswerUsesTheShopFigure()
    {
        $calls = [];
        Fixtures::fakeCaller([
            Fixtures::apiResponse(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'captured'], self::KEY),
            Fixtures::apiResponse(['Tid' => 'T1', 'Status' => 'refunded'], self::KEY),
        ], $calls);

        $this->assertTrue((new RefundService(new Gateway(self::KEY, new Settings())))->refund('T1', 1234, 1234, 0)->success);
    }

    public function testRefundIsRefusedWhenTheTransactionCannotBeRead()
    {
        $calls = [];
        Fixtures::fakeCaller([json_encode(['Code' => 99, 'Error' => 'Unavailable'])], $calls);

        $this->expectException(InvalidArgumentException::class);
        (new RefundService(new Gateway(self::KEY, new Settings())))->refund('T1', 100, 1234, 0);
    }

    public function testFailedTransactionIsNotRefunded()
    {
        $calls = [];
        Fixtures::fakeCaller([Fixtures::apiResponse(['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'failed', 'Amount' => '12.34'], self::KEY)], $calls);

        $this->expectException(InvalidArgumentException::class);
        (new RefundService(new Gateway(self::KEY, new Settings())))->refund('T1', 100, 1234, 0);
    }
}
