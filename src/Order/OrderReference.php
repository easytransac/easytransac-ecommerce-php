<?php

namespace EasyTransac\Commerce\Order;

/**
 * OrderId sent to the API. An optional per-shop prefix keeps references apart when several shops share
 * one EasyTransac application.
 */
final class OrderReference
{
    public static function build(string $prefix, $orderId): string
    {
        return $prefix . $orderId;
    }

    /**
     * @return int|null The shop order id, null when the reference belongs to another shop
     */
    public static function parse(string $prefix, string $reference): ?int
    {
        if ($prefix !== '') {
            if (strpos($reference, $prefix) !== 0) {
                return null;
            }
            $reference = substr($reference, strlen($prefix));
        }

        return ctype_digit($reference) && $reference !== '' && $reference[0] !== '0' ? (int) $reference : null;
    }
}
