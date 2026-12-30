<?php

namespace Turmite\OpenCart;

/**
 * The Turmite tab on the order page of the admin.
 */
final class OrderPanel
{
    /**
     * @param object $registry registry of OpenCart, with the admin texts of the extension loaded
     *
     * @return array{invoices: array<int, array<string, string>>, events: array<int, array<string, string>>} texts that are safe for HTML
     */
    public static function data($registry, int $orderId): array
    {
        $language = $registry->get('language');
        $store = new Store($registry->get('db'));
        $invoices = [];
        foreach ($store->getInvoices($orderId) as $invoice) {
            $invoices[] = self::escape([
                'text' => sprintf($language->get('text_invoice'), $invoice['invoice_id']),
                'url' => $invoice['invoice_url'],
            ]);
        }
        $events = [];
        foreach ($store->getEvents($orderId) as $event) {
            $note = $event['note'] === '' ? '' : sprintf($language->get('text_note_' . $event['note']), $event['mismatch']);
            $events[] = self::escape([
                'date' => $event['date_added'],
                'payment_id' => $event['payment_id'],
                'status' => $event['status'],
                'received' => sprintf($language->get('text_received'), $event['actually_paid'], $event['pay_amount'], strtoupper($event['pay_currency'])),
                'note' => $note,
                'transaction' => $event['payin_hash'] === '' ? '' : sprintf($language->get('text_transaction'), $event['payin_hash']),
            ]);
        }

        return ['invoices' => $invoices, 'events' => $events];
    }

    /**
     * @param array<string, string> $texts
     *
     * @return array<string, string>
     */
    private static function escape(array $texts): array
    {
        return array_map(static function (string $text): string {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        }, $texts);
    }
}
