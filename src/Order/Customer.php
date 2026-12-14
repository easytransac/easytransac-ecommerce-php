<?php

namespace EasyTransac\Commerce\Order;

/**
 * Payer details sent with a payment request. Only non-empty values are sent.
 */
final class Customer
{
    /** @var array<string, string> */
    private $fields = [];

    /**
     * @param array<string, string|null> $fields Keys: email, firstname, lastname, address, zipCode, city,
     *                                           country (ISO2 or ISO3), phone, callingCode, company
     */
    public function __construct(array $fields)
    {
        foreach ($fields as $key => $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $this->fields[$key] = $value;
            }
        }
    }

    public function get(string $key): ?string
    {
        return $this->fields[$key] ?? null;
    }

    public function email(): ?string
    {
        return $this->get('email');
    }
}
