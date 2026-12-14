<?php

namespace EasyTransac\Commerce\Order;

use EasyTransac\Commerce\Api\Gateway;
use EasyTransac\Commerce\Notification\InvalidNotification;
use EasyTransac\Commerce\Notification\NotificationReader;

/**
 * Customer back from the payment page, the Drop-in or 3DS. The browser data is never trusted to change
 * an order: its signature is checked, then the transaction is read from the API, server to server.
 */
final class ReturnHandler
{
    /** @var NotificationReader */
    private $reader;
    /** @var EventProcessor */
    private $processor;

    public function __construct(NotificationReader $reader, EventProcessor $processor)
    {
        $this->reader = $reader;
        $this->processor = $processor;
    }

    /**
     * @param callable(string $keyName): ?Gateway $gatewayFor Gateway of the API key that signed the return
     * @return string|null The order reference when the return was authentic, null otherwise
     */
    public function handle(array $post, string $rawBody, array $server, callable $gatewayFor): ?string
    {
        try {
            $signed = $this->reader->read($post, $rawBody, $server);
        } catch (InvalidNotification $e) {
            return null;
        }
        if ($signed->tid === '' || $signed->orderReference === '') {
            return null;
        }

        $gateway = $gatewayFor((string) $signed->keyName);
        $current = $gateway !== null ? $gateway->status($signed->tid) : null;
        if ($current !== null && $current->orderReference === $signed->orderReference) {
            try {
                $this->processor->process($current, $gateway);
            } catch (\RuntimeException $e) {
                // The notification is being handled at the same moment: it will settle the order.
            }
        }

        return $signed->orderReference;
    }
}
