<?php

namespace EasyTransac\Commerce\Support;

use InvalidArgumentException;

/**
 * Amounts are handled as integer cents: the API takes cents and returns decimal strings.
 */
final class Money
{
    /**
     * Converts a decimal amount ("12.34", 12.34, "12,34", 12) to cents without float rounding errors.
     *
     * @param string|int|float $amount
     */
    public static function toCents($amount): int
    {
        if (is_int($amount)) {
            return $amount * 100;
        }

        if (is_float($amount)) {
            if (!is_finite($amount)) {
                throw new InvalidArgumentException('Invalid amount');
            }
            $amount = number_format($amount, 2, '.', '');
        }

        $value = str_replace([' ', ','], ['', '.'], trim((string) $amount));
        if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,2})(\d*))?$/', $value, $m)) {
            throw new InvalidArgumentException('Invalid amount: ' . $value);
        }

        // Rounded half up like floats: platforms store totals with up to 6 decimals.
        $cents = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0') + ((int) (($m[4] ?? '')[0] ?? 0) >= 5 ? 1 : 0);

        return $m[1] === '-' ? -$cents : $cents;
    }

    public static function toDecimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
