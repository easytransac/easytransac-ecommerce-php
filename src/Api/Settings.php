<?php

namespace EasyTransac\Commerce\Api;

/**
 * Connection settings of a shop. One API key per payment method: each one is an EasyTransac
 * application, with its own notification URL.
 */
final class Settings
{
    public const SANDBOX = 'sandbox';
    public const PRODUCTION = 'production';

    /** @var string */
    public $environment;
    /** @var string|null CA bundle for hosts whose certificate store is missing or outdated */
    public $caBundle;
    /** @var int */
    public $timeout;
    /** @var string|null API base URL replacing the environment's, for acceptance tests against a simulator */
    public $apiUrl;
    /** @var string|null Base URL of the Drop-in script, same purpose */
    public $scriptBaseUrl;

    public function __construct(string $environment = self::PRODUCTION, ?string $caBundle = null, int $timeout = 30)
    {
        $this->environment = $environment === self::SANDBOX ? self::SANDBOX : self::PRODUCTION;
        $this->caBundle = $caBundle !== '' ? $caBundle : null;
        $this->timeout = $timeout;
    }

    public function dropinScriptUrl(): string
    {
        if ($this->scriptBaseUrl) {
            return rtrim($this->scriptBaseUrl, '/') . '/api/js/v1/dropin.js';
        }

        return $this->environment === self::SANDBOX
            ? 'https://sandbox.easytransac.com/api/js/v1/dropin.js'
            : 'https://www.easytransac.com/api/js/v1/dropin.js';
    }
}
