<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Commerce\Notification\InvalidNotification;
use EasyTransac\Commerce\Notification\NotificationReader;
use EasyTransac\Core\Security;
use PHPUnit\Framework\TestCase;

class NotificationReaderTest extends TestCase
{
    private const PAYLOAD = [
        'NotificationType' => 'transaction', 'OperationType' => 'payment', 'Tid' => 'T1', 'OrderId' => '42',
        'Status' => 'captured', 'Amount' => '12.34', 'Currency' => 'EUR', 'Client' => ['Id' => 'C9', 'Email' => 'a@b.c'],
    ];

    private function reader(): NotificationReader
    {
        return new NotificationReader(['card' => 'card-key', 'sepa' => 'sepa-key', 'paybybank' => '']);
    }

    public function testFormNotificationSignedWithAnyConfiguredKey()
    {
        $event = $this->reader()->read(Fixtures::signedPost(self::PAYLOAD, 'sepa-key'), '', []);
        $this->assertSame('sepa', $event->keyName);
        $this->assertSame('42', $event->orderReference);
        $this->assertSame(1234, $event->amountCents);
        $this->assertSame('C9', $event->clientId);
    }

    public function testKeyIsNotChosenFromTheNotification()
    {
        // Signed without key, claiming the Pay by Bank operation whose key is not configured.
        $forged = self::PAYLOAD;
        $forged['OperationType'] = 'paybybank';
        $this->expectException(InvalidNotification::class);
        $this->reader()->read(Fixtures::signedPost($forged, ''), '', []);
    }

    public function testUnknownKeyIsRefused()
    {
        $this->expectException(InvalidNotification::class);
        $this->reader()->read(Fixtures::signedPost(self::PAYLOAD, 'attacker'), '', []);
    }

    public function testTamperedAmountIsRefused()
    {
        $post = Fixtures::signedPost(self::PAYLOAD, 'card-key');
        $post['Amount'] = '0.01';
        $this->expectException(InvalidNotification::class);
        $this->reader()->read($post, '', []);
    }

    public function testNoKeyConfigured()
    {
        $this->expectException(InvalidNotification::class);
        (new NotificationReader(['card' => '', 'sepa' => null]))->read(Fixtures::signedPost(self::PAYLOAD, ''), '', []);
    }

    public function testJsonNotification()
    {
        $body = json_encode(Fixtures::signedPost(self::PAYLOAD, 'card-key'));
        $event = $this->reader()->read([], $body, ['CONTENT_TYPE' => 'application/json; charset=utf-8']);
        $this->assertSame('card', $event->keyName);
        $this->assertSame('captured', $event->status);
    }

    public function testVersion2Notification()
    {
        $body = json_encode(self::PAYLOAD);
        $server = ['HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'card-key'), 'CONTENT_TYPE' => 'application/json'];
        $event = $this->reader()->read([], $body, $server);
        $this->assertSame('T1', $event->tid);
        $this->assertSame('C9', $event->clientId);
    }

    public function testVersion2WithWrongHmac()
    {
        $body = json_encode(self::PAYLOAD);
        $this->expectException(InvalidNotification::class);
        $this->reader()->read([], $body, ['HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'other')]);
    }

    public function testSignatureCoversNestedBlocks()
    {
        $post = Fixtures::signedPost(self::PAYLOAD + ['Products' => [['Id' => 'P1', 'Amount' => '12.34']]], 'card-key');
        $this->assertSame('T1', $this->reader()->read($post, '', [])->tid);
        $this->assertNotEmpty(Security::getSignature($post, 'card-key'));
    }

    public function testPlaceholderKeysNeverSign()
    {
        $this->expectException(\EasyTransac\Commerce\Notification\InvalidNotification::class);
        $post = ['Tid' => 'T1', 'OrderId' => '42', 'Status' => 'captured', 'Amount' => '12.34'];
        ksort($post);
        $post['Signature'] = \EasyTransac\Core\Security::getSignature($post, '0');
        (new NotificationReader(['card' => '0', 'sepa' => '']))->read($post, '', []);
    }
}
