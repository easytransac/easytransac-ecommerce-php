<?php

namespace EasyTransac\Commerce\Tests;

use EasyTransac\Commerce\Support\Locale;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function cases(): array
    {
        return [
            'national with country' => ['06 12 34 56 78', 'FR', ['0612345678', '33']],
            'international of the country' => ['+33 6 12 34 56 78', 'FR', ['612345678', '33']],
            '00 prefix' => ['0033612345678', 'FRA', ['612345678', '33']],
            'international of another country' => ['+49 151 2345678', 'FR', ['491512345678', null]],
            'national, unknown country' => ['0612345678', 'XX', ['0612345678', null]],
            'national, no country' => ['0612345678', null, ['0612345678', null]],
            'belgium iso3' => ['0470 12 34 56', 'BEL', ['0470123456', '32']],
            'parenthesised prefix' => ['(+33) 6 12 34 56 78', 'FR', ['612345678', '33']],
            'empty' => ['', 'FR', [null, null]],
            'no digit' => ['n/a', 'FR', [null, null]],
        ];
    }

    /**
     * @dataProvider cases
     */
    public function testPhone(string $phone, ?string $country, array $expected)
    {
        $this->assertSame($expected, Locale::phone($phone, $country));
    }
}
