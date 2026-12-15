<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Commerce\Order\OrderReference;
use EasyTransac\Commerce\Order\Plan;
use EasyTransac\Commerce\Support\ClientIp;
use EasyTransac\Commerce\Support\Locale;
use EasyTransac\Commerce\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SupportTest extends TestCase
{
    /**
     * @dataProvider amounts
     */
    public function testToCents($input, int $cents)
    {
        $this->assertSame($cents, Money::toCents($input));
    }

    public function amounts(): array
    {
        return [
            ['12.34', 1234], [12.34, 1234], ['12,3', 1230], [12, 1200], ['0.07', 7],
            [0.1 + 0.2, 30], [19.99, 1999], ['1 234.50', 123450], ['10.999', 1100], ['10.994', 1099], ['19.120000', 1912], ['-5.105', -511], ['-5.10', -510],
        ];
    }

    public function testRejectsGarbage()
    {
        $this->expectException(InvalidArgumentException::class);
        Money::toCents('12.3a');
    }

    public function testInstallmentsFirstCharge()
    {
        $this->assertSame(3334, Plan::installments(3)->firstChargeCents(10001));
        $this->assertSame(2000, Plan::installments(4, 'monthly', 2000)->firstChargeCents(10000));
        $this->assertSame(990, Plan::rebill('monthly')->firstChargeCents(990));
        $this->assertSame(1500, Plan::rebill('monthly', 1500)->firstChargeCents(990));
        $this->assertSame(5000, Plan::single()->firstChargeCents(5000));
    }

    public function testInstallmentBounds()
    {
        $this->expectException(InvalidArgumentException::class);
        Plan::installments(1);
    }

    public function testOrderReference()
    {
        $this->assertSame('WC-42', OrderReference::build('WC-', 42));
        $this->assertSame(42, OrderReference::parse('WC-', 'WC-42'));
        $this->assertSame(42, OrderReference::parse('', '42'));
        $this->assertNull(OrderReference::parse('WC-', 'PS-42'));
        $this->assertNull(OrderReference::parse('', '42abc'));
        $this->assertNull(OrderReference::parse('', '042'));
        $this->assertNull(OrderReference::parse('', ''));
    }

    public function testLocale()
    {
        $this->assertSame('FRA', Locale::country('fr'));
        $this->assertSame('BEL', Locale::country('BEL'));
        $this->assertNull(Locale::country('XX'));
        $this->assertSame('ENG', Locale::language('en_US'));
        $this->assertSame('FRE', Locale::language('xx'));
        $this->assertSame('DEU', Locale::language('de-DE'));
    }

    public function testClientIpIgnoresForwardedHeadersByDefault()
    {
        $server = ['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4'];
        $this->assertSame('203.0.113.5', ClientIp::fromServer($server));
        $this->assertSame('1.2.3.4', ClientIp::fromServer($server, true));
        $this->assertSame('1.2.3.4', ClientIp::fromServer($server + ['HTTP_CF_CONNECTING_IP' => 'junk'], true));
        $this->assertSame('0.0.0.0', ClientIp::fromServer([]));
    }
}
