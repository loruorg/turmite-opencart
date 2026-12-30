<?php

namespace Turmite\OpenCart;

/**
 * What an IPN changes on an order. This class reads and writes nothing.
 */
final class Decision
{
    public const NONE = 'none';
    public const PAY = 'pay';
    public const HOLD = 'hold';
    public const CANCEL = 'cancel';
    public const REFUND = 'refund';

    public const STATE_WAITING = 'waiting';
    public const STATE_HOLD = 'hold';
    public const STATE_OTHER = 'other';

    /** @var string one of the action constants */
    public string $action;

    /** @var string why, for the merchant: mismatch, double, more, older, late, partial or empty */
    public string $note;

    /** @var string[] fields of the IPN that do not agree with the order */
    public array $mismatch;

    /**
     * @param string[] $mismatch
     */
    private function __construct(string $action, string $note = '', array $mismatch = [])
    {
        $this->action = $action;
        $this->note = $note;
        $this->mismatch = $mismatch;
    }

    /**
     * @param string $total order total as a decimal string
     * @param string $currency ISO code of the order currency
     * @param string[] $invoiceIds Turmite invoices of the order
     * @param string $state one of the state constants
     * @param bool $wasPaid the order is paid, or was paid at one time
     * @param bool $paidByThis this payment paid the order
     * @param array<string|int, string> $seen latest updated_at of each payment of the order, by payment ID
     */
    public static function make(
        Payment $payment,
        string $total,
        string $currency,
        array $invoiceIds,
        string $state,
        bool $wasPaid,
        bool $paidByThis,
        array $seen
    ): self {
        $mismatch = [];
        if (!in_array($payment->invoiceId, $invoiceIds, true)) {
            $mismatch[] = 'invoice_id';
        }
        if (strtolower($payment->priceCurrency) !== strtolower($currency)) {
            $mismatch[] = 'price_currency';
        }
        if (!is_numeric($payment->priceAmount) || (float) $payment->priceAmount !== (float) $total) {
            $mismatch[] = 'price_amount';
        }
        if ($mismatch) {
            return new self($wasPaid || $state === self::STATE_HOLD ? self::NONE : self::HOLD, 'mismatch', $mismatch);
        }

        if (in_array($payment->status, ['waiting', 'confirming', 'confirmed'], true)) {
            return new self(self::NONE);
        }

        // Turmite repeats a failed IPN for two days, so an old status can arrive after a newer one.
        if (isset($seen[$payment->id]) && strcmp($payment->updatedAt, $seen[$payment->id]) < 0) {
            return new self(self::NONE, 'late');
        }

        if ($payment->status === 'finished') {
            if (!$wasPaid) {
                return new self(self::PAY);
            }

            return new self(self::NONE, $paidByThis ? 'more' : 'double');
        }
        if ($payment->status === 'refunded' && $wasPaid) {
            return new self($paidByThis ? self::REFUND : self::NONE);
        }

        // The customer can change the coin, which makes a new payment. The old one then expires.
        foreach (array_keys($seen) as $id) {
            if (self::compareIds((string) $id, $payment->id) > 0) {
                return new self(self::NONE, 'older');
            }
        }

        if ($payment->status === 'partially_paid' && !$wasPaid) {
            return new self($state === self::STATE_HOLD ? self::NONE : self::HOLD, 'partial');
        }
        if ($payment->status === 'refunded' && $state === self::STATE_HOLD) {
            return new self(self::REFUND);
        }
        if (in_array($payment->status, ['expired', 'failed'], true) && $state === self::STATE_WAITING) {
            return new self(self::CANCEL);
        }

        return new self(self::NONE);
    }

    /**
     * Compares two decimal IDs that can be larger than an integer.
     */
    private static function compareIds(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }
}
