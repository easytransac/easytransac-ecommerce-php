<?php

namespace EasyTransac\Commerce\Notification;

use EasyTransac\Core\PaymentNotification;
use RuntimeException;

/**
 * Reads and authenticates a push notification.
 *
 * The signature is checked against every API key configured in the shop: the key is never chosen from a
 * value of the notification itself, which the sender controls.
 */
final class NotificationReader
{
    /** @var array<string, string> */
    private $keys;

    /**
     * @param array<string, string|null> $keys Configured API keys by name ("card", "sepa", "paybybank"); empty or malformed ones are ignored
     */
    public function __construct(array $keys)
    {
        $this->keys = array_filter(array_map(static function ($key) {
            return trim((string) $key);
        }, $keys), static function ($key) {
            // A placeholder left in a setting ("0", "test") must never become a signing key.
            return (bool) preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $key);
        });
    }

    /**
     * @param array  $post    Raw form fields ($_POST before any platform escaping)
     * @param string $rawBody Raw request body (php://input)
     * @param array  $server  $_SERVER
     */
    public function read(array $post, string $rawBody, array $server): Event
    {
        if (!$this->keys) {
            throw new InvalidNotification('No API key configured');
        }

        $signature = (string) ($server['HTTP_X_SIGNATURE'] ?? '');
        $contentType = strtolower((string) ($server['CONTENT_TYPE'] ?? ($server['HTTP_CONTENT_TYPE'] ?? '')));
        $json = null;
        if ($signature === '' && strpos($contentType, 'json') !== false) {
            $json = json_decode($rawBody, true);
            if (!is_array($json)) {
                throw new InvalidNotification('Invalid JSON body');
            }
        }

        foreach ($this->keys as $name => $key) {
            try {
                if ($signature !== '') {
                    PaymentNotification::getContentV2($rawBody, $signature, $key);
                    $data = json_decode($rawBody, true);
                } else {
                    $data = $json ?? $post;
                    PaymentNotification::getContent($data, $key);
                }
            } catch (RuntimeException $e) {
                continue;
            }

            // The verified payload itself: entity serialization flattens nested blocks such as Client.
            $event = Event::fromArray(is_array($data) ? $data : [], (string) $name);
            $event->needsConfirmation = $signature === '';

            return $event;
        }

        throw new InvalidNotification('Signature does not match any configured API key');
    }
}
