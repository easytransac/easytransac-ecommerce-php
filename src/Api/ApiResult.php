<?php

namespace EasyTransac\Commerce\Api;

/**
 * Outcome of an API call. A transport failure is distinct from a refusal: the operation may have
 * happened, so it must never be retried blindly (read the status instead).
 */
final class ApiResult
{
    /** @var bool */
    public $success;
    /** @var bool No usable answer was received (timeout, TLS, invalid signature) */
    public $transportError;
    /** @var string|int|null */
    public $errorCode;
    /** @var string|null */
    public $errorMessage;
    /** @var array Response fields */
    public $data;

    public function __construct(bool $success, array $data = [], $errorCode = null, ?string $errorMessage = null, bool $transportError = false)
    {
        $this->success = $success;
        $this->data = $data;
        $this->errorCode = $errorCode;
        $this->errorMessage = $errorMessage;
        $this->transportError = $transportError;
    }

    /**
     * @return mixed
     */
    public function get(string $field)
    {
        foreach ($this->data as $key => $value) {
            if (strcasecmp((string) $key, $field) === 0) {
                return $value;
            }
        }

        return null;
    }
}
