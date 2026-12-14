<?php

namespace EasyTransac\Commerce\Support;

/**
 * The payer IP sent for 3DS and fraud scoring. Forwarding headers are client-controlled:
 * they are only read when the shop declares a trusted reverse proxy.
 */
final class ClientIp
{
    /**
     * @param array $server $_SERVER
     * @param bool $behindTrustedProxy Platform setting: the shop runs behind a proxy that sets the header
     */
    public static function fromServer(array $server, bool $behindTrustedProxy = false): string
    {
        $remote = (string) ($server['REMOTE_ADDR'] ?? '');

        if ($behindTrustedProxy) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $header) {
                if (!empty($server[$header])) {
                    $candidate = trim(explode(',', (string) $server[$header])[0]);
                    if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                        return $candidate;
                    }
                }
            }
        }

        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }
}
