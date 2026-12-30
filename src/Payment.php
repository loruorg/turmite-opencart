<?php

namespace Turmite\OpenCart;

/**
 * The payment object of an IPN.
 */
final class Payment
{
    public string $id;
    public string $status;
    public string $orderId;
    public string $invoiceId;
    public string $priceAmount;
    public string $priceCurrency;
    public string $payAmount;
    public string $actuallyPaid;
    public string $payCurrency;
    public string $network;
    public string $payinHash;
    public string $updatedAt;

    /**
     * @param array<string, mixed> $data
     */
    private function __construct(array $data)
    {
        $this->id = self::text($data['payment_id'] ?? null);
        $this->status = self::text($data['payment_status'] ?? null);
        $this->orderId = self::text($data['order_id'] ?? null);
        $this->invoiceId = self::text($data['invoice_id'] ?? null);
        $this->priceAmount = self::decimal($data['price_amount'] ?? null);
        $this->priceCurrency = self::text($data['price_currency'] ?? null);
        $this->payAmount = self::decimal($data['pay_amount'] ?? null);
        $this->actuallyPaid = self::decimal($data['actually_paid'] ?? null);
        $this->payCurrency = self::text($data['pay_currency'] ?? null);
        $this->network = self::text($data['network'] ?? null);
        $this->payinHash = self::text($data['payin_hash'] ?? null);
        $this->updatedAt = self::text($data['updated_at'] ?? null);
    }

    /**
     * @return self|null null when the body is not a JSON object with a payment
     */
    public static function fromJson(string $body): ?self
    {
        // Numbers become strings, so an amount and an ID keep each digit.
        $body = (string) preg_replace_callback('/"(?:[^"\\\\]++|\\\\.)*+"|-?\d[\d.eE+-]*/s', static function (array $token): string {
            return $token[0][0] === '"' ? $token[0] : '"' . $token[0] . '"';
        }, $body);
        $data = json_decode($body, true, 64);
        if (!is_array($data)) {
            return null;
        }
        $payment = new self($data);
        $valid = preg_match('/^\d{1,20}$/D', $payment->id) === 1 && preg_match('/^[a-z_-]{1,32}$/D', $payment->status) === 1;

        return $valid ? $payment : null;
    }

    /**
     * @param mixed $value
     */
    private static function text($value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * A JSON number without an exponent and without zeros at the end: 1.50e-7 is "0.00000015".
     *
     * @param mixed $value
     */
    private static function decimal($value): string
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d{1,2}))?$/D', self::text($value), $part) !== 1) {
            return '';
        }
        $digits = $part[1] . ($part[2] ?? '');
        $point = strlen($part[1]) + (int) ($part[3] ?? 0);
        if ($point < 1) {
            $digits = str_repeat('0', 1 - $point) . $digits;
            $point = 1;
        }
        $digits = str_pad($digits, $point, '0');
        $whole = ltrim(substr($digits, 0, $point), '0');
        $fraction = rtrim(substr($digits, $point), '0');

        return ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
    }
}
