<?php

namespace EasyTransac\Commerce\Order;

use InvalidArgumentException;

/**
 * How an order is charged: at once, in installments (MultiplePayments) or as a subscription (Rebill).
 */
final class Plan
{
    public const SINGLE = 'single';
    public const INSTALLMENTS = 'installments';
    public const REBILL = 'rebill';

    public const RECURRENCES = ['daily', 'weekly', 'monthly', 'bimonthly', 'quarterly', 'biannual', 'yearly'];

    /** @var string */
    private $type;
    /** @var int */
    private $count;
    /** @var string */
    private $recurrence;
    /** @var int|null */
    private $downPaymentCents;

    private function __construct(string $type, int $count, string $recurrence, ?int $downPaymentCents)
    {
        if (!in_array($recurrence, self::RECURRENCES, true)) {
            throw new InvalidArgumentException('Unknown recurrence: ' . $recurrence);
        }
        if ($downPaymentCents !== null && $downPaymentCents <= 0) {
            throw new InvalidArgumentException('Down payment must be positive');
        }
        $this->type = $type;
        $this->count = $count;
        $this->recurrence = $recurrence;
        $this->downPaymentCents = $downPaymentCents;
    }

    public static function single(): self
    {
        return new self(self::SINGLE, 1, 'monthly', null);
    }

    public static function installments(int $count, string $recurrence = 'monthly', ?int $downPaymentCents = null): self
    {
        if ($count < 2 || $count > 12) {
            throw new InvalidArgumentException('Installments must be between 2 and 12');
        }

        return new self(self::INSTALLMENTS, $count, $recurrence, $downPaymentCents);
    }

    /**
     * @param int|null $firstPaymentCents First charge when it differs from the recurring amount (sign-up fee, prorata)
     */
    public static function rebill(string $recurrence, ?int $firstPaymentCents = null): self
    {
        return new self(self::REBILL, 0, $recurrence, $firstPaymentCents);
    }

    public function type(): string
    {
        return $this->type;
    }

    public function isSingle(): bool
    {
        return $this->type === self::SINGLE;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function recurrence(): string
    {
        return $this->recurrence;
    }

    public function downPaymentCents(): ?int
    {
        return $this->downPaymentCents;
    }

    /**
     * Amount of the first charge, as computed by the API (CheckComponent::_rebill).
     *
     * @param int $amountCents Order total for installments, recurring amount for a rebill
     */
    public function firstChargeCents(int $amountCents): int
    {
        if ($this->downPaymentCents !== null) {
            return $this->downPaymentCents;
        }
        if ($this->type === self::INSTALLMENTS) {
            return (int) ceil($amountCents / $this->count);
        }

        return $amountCents;
    }
}
