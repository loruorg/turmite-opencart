<?php

namespace Turmite\OpenCart;

/**
 * What the checkout and the IPN of OpenCart 3 and 4 have in common.
 */
final class Gateway
{
    private const PREFIX = Settings::CODE . '_';

    /** The status setting of each action. */
    private const STATUS_OF_ACTION = [
        Decision::PAY => 'paid',
        Decision::HOLD => 'hold',
        Decision::CANCEL => 'expired',
        Decision::REFUND => 'refunded',
    ];

    private Store $store;

    /** @var object */
    private $config;

    /** @var object */
    private $currency;

    /** @var object */
    private $language;

    /** @var object */
    private $log;

    /** @var callable(int): array<string, mixed> */
    private $getOrder;

    /** @var callable(int, int, string, bool): mixed */
    private $addHistory;

    /**
     * @param object $registry registry of OpenCart
     * @param callable(int): array<string, mixed> $getOrder order by ID, empty when it does not exist
     * @param callable(int, int, string, bool): mixed $addHistory order ID, status ID, comment, tell the customer
     */
    public function __construct($registry, callable $getOrder, callable $addHistory)
    {
        $this->store = new Store($registry->get('db'));
        $this->config = $registry->get('config');
        $this->currency = $registry->get('currency');
        $this->language = $registry->get('language');
        $this->log = $registry->get('log');
        $this->getOrder = $getOrder;
        $this->addHistory = $addHistory;
    }

    /**
     * Makes the Turmite invoice of an order and gives the order the "waiting" status.
     *
     * @param array<string, mixed> $order
     * @param array{ipn: string, success: string, cancel: string} $urls
     *
     * @return string|null the invoice URL, or null when Turmite made no invoice
     */
    public function start(array $order, array $urls): ?string
    {
        $orderId = (int) $order['order_id'];
        $api = new Api((string) $this->config->get(self::PREFIX . 'url'), (string) $this->config->get(self::PREFIX . 'api_key'));
        try {
            $invoice = $api->createInvoice([
                'price_amount' => $this->total($order),
                'price_currency' => strtolower($order['currency_code']),
                'order_id' => (string) $orderId,
                'order_description' => sprintf($this->language->get('text_order_description'), $orderId),
                'ipn_callback_url' => $urls['ipn'],
                'success_url' => $urls['success'],
                'cancel_url' => $urls['cancel'],
            ]);
        } catch (ApiException $e) {
            $this->log->write(sprintf('Turmite: no invoice for order %d: %s (HTTP %d %s)', $orderId, $e->getMessage(), $e->getCode(), $e->errorCode));

            return null;
        }
        $this->store->addInvoice($orderId, $invoice['id'], $invoice['url']);
        ($this->addHistory)(
            $orderId,
            $this->statusId('waiting'),
            sprintf($this->language->get('text_history_waiting'), $invoice['url']),
            true
        );

        return $invoice['url'];
    }

    /**
     * Handles an IPN.
     *
     * @param array<string, mixed> $server
     *
     * @return int the HTTP status of the answer
     */
    public function handleIpn(string $body, array $server): int
    {
        $timestamp = (string) ($server['HTTP_X_TURMITE_TIMESTAMP'] ?? '');
        $signature = (string) ($server['HTTP_X_TURMITE_SIGNATURE'] ?? '');
        if (!Signature::verify($body, $timestamp, $signature, (string) $this->config->get(self::PREFIX . 'ipn_secret'))) {
            return 401;
        }
        if (!is_array(json_decode($body, true))) {
            return 400;
        }
        $payment = Payment::fromJson($body);
        if ($payment === null) {
            // A test event has no payment.
            return 200;
        }

        $orderId = ctype_digit($payment->orderId) ? (int) $payment->orderId : 0;
        try {
            if ($orderId === 0 || !($this->getOrder)($orderId) || !$this->store->getInvoices($orderId)) {
                return 404;
            }
            $this->store->locked($orderId, function () use ($payment, $orderId): void {
                $this->apply($payment, $orderId);
            });
        } catch (\Throwable $e) {
            $this->log->write(sprintf('Turmite: IPN for payment %s failed: %s', $payment->id, $e->getMessage()));

            return 500;
        }

        return 200;
    }

    /**
     * The customer came back from the invoice without a payment. An order that still waits gives its stock back. A
     * payment that arrives later makes it paid.
     */
    public function cancel(int $orderId): void
    {
        $this->store->locked($orderId, function () use ($orderId): void {
            $order = ($this->getOrder)($orderId);
            $events = $this->store->getEvents($orderId);
            if ($order && $this->state($order, $events) === Decision::STATE_WAITING && !$this->isPaid($order, $events)) {
                ($this->addHistory)($orderId, $this->statusId('expired'), $this->language->get('text_history_cancelled'), false);
            }
        });
    }

    /**
     * What the customer sees after the payment.
     *
     * @return array{paid: bool, url: string} url is empty when the order has no invoice
     */
    public function getStatus(int $orderId): array
    {
        $order = ($this->getOrder)($orderId);

        return [
            'paid' => $order && $this->isPaid($order, $this->store->getEvents($orderId)),
            'url' => $this->store->getInvoices($orderId)[0]['invoice_url'] ?? '',
        ];
    }

    private function apply(Payment $payment, int $orderId): void
    {
        $order = ($this->getOrder)($orderId);
        $events = $this->store->getEvents($orderId);
        foreach ($events as $event) {
            if ($event['payment_id'] === $payment->id && $event['status'] === $payment->status && $event['actually_paid'] === $payment->actuallyPaid) {
                if (!$event['applied']) {
                    $this->finishChange($event, $payment, $order);
                }

                return;
            }
        }

        $decision = $this->decide($payment, $order, $events);
        $eventId = $this->store->addEvent($orderId, $payment, $decision);
        $this->change($decision->action, $decision->mismatch, $payment, $orderId);
        $this->store->setApplied($eventId);
    }

    /**
     * An error stopped the change of this event, for example a mail server that did not answer. OpenCart can have changed
     * the status before the error, and a second change would count the stock two times.
     *
     * @param array<string, string> $event
     * @param array<string, mixed> $order
     */
    private function finishChange(array $event, Payment $payment, array $order): void
    {
        $status = self::STATUS_OF_ACTION[$event['action']] ?? '';
        if ($status !== '' && (int) $order['order_status_id'] !== $this->statusId($status)) {
            $this->change($event['action'], array_filter(explode(', ', $event['mismatch'])), $payment, (int) $order['order_id']);
        }
        $this->store->setApplied((int) $event['turmite_event_id']);
    }

    /**
     * @param array<string, mixed> $order
     * @param array<int, array<string, string>> $events
     */
    private function decide(Payment $payment, array $order, array $events): Decision
    {
        $seen = [];
        $paidByThis = false;
        foreach ($events as $event) {
            $seen[$event['payment_id']] = max($seen[$event['payment_id']] ?? '', $event['payment_updated_at']);
            $paidByThis = $paidByThis || ($event['action'] === Decision::PAY && $event['payment_id'] === $payment->id);
        }

        return Decision::make(
            $payment,
            $this->total($order),
            $order['currency_code'],
            array_column($this->store->getInvoices((int) $order['order_id']), 'invoice_id'),
            $this->state($order, $events),
            $this->isPaid($order, $events),
            $paidByThis,
            $seen
        );
    }

    /**
     * The order total in the order currency, as a decimal string.
     *
     * @param array<string, mixed> $order
     */
    private function total(array $order): string
    {
        $decimals = (int) $this->currency->getDecimalPlace($order['currency_code']);

        return number_format(round((float) $order['total'] * (float) $order['currency_value'], $decimals), $decimals, '.', '');
    }

    /**
     * @param array<string, mixed> $order
     * @param array<int, array<string, string>> $events
     */
    private function state(array $order, array $events): string
    {
        $status = (int) $order['order_status_id'];
        $actions = array_diff(array_column($events, 'action'), [Decision::NONE]);
        // The same OpenCart status can mean both "waiting" and "on hold", so look at the last change too.
        if (end($actions) === Decision::HOLD && $status === $this->statusId('hold')) {
            return Decision::STATE_HOLD;
        }

        return $status === $this->statusId('waiting') ? Decision::STATE_WAITING : Decision::STATE_OTHER;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<int, array<string, string>> $events
     */
    private function isPaid(array $order, array $events): bool
    {
        $status = (int) $order['order_status_id'];
        $unpaid = array_map([$this, 'statusId'], ['waiting', 'hold', 'expired', 'refunded']);

        // The merchant can also set a paid status by hand, for example after a bank transfer.
        return in_array(Decision::PAY, array_column($events, 'action'), true)
            || (in_array($status, Settings::paidStatusIds($this->config), true) && !in_array($status, $unpaid, true));
    }

    /**
     * @param string[] $mismatch
     */
    private function change(string $action, array $mismatch, Payment $payment, int $orderId): void
    {
        if (!isset(self::STATUS_OF_ACTION[$action])) {
            return;
        }
        $coin = strtoupper($payment->payCurrency);
        switch ($action) {
            case Decision::PAY:
                $comment = sprintf($this->language->get('text_history_paid'), $payment->id, $payment->actuallyPaid . ' ' . $coin);
                break;
            case Decision::HOLD:
                $comment = $mismatch
                    ? sprintf($this->language->get('text_history_mismatch'), $payment->id, implode(', ', $mismatch))
                    : sprintf($this->language->get('text_history_partial'), $payment->id, $payment->actuallyPaid, $payment->payAmount, $coin);
                break;
            default:
                $comment = sprintf($this->language->get('text_history_' . self::STATUS_OF_ACTION[$action]), $payment->id);
        }
        $tellCustomer = in_array($action, [Decision::PAY, Decision::REFUND], true);
        ($this->addHistory)($orderId, $this->statusId(self::STATUS_OF_ACTION[$action]), $comment, $tellCustomer);
    }

    private function statusId(string $status): int
    {
        return (int) $this->config->get(self::PREFIX . $status . '_status_id');
    }
}
