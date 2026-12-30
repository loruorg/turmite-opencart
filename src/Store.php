<?php

namespace Turmite\OpenCart;

/**
 * The tables of the extension, and the locks. The database object of OpenCart 3 and 4 has the same methods.
 */
final class Store
{
    private const LOCK_TIMEOUT = 15;

    /** @var object */
    private $db;

    /**
     * @param object $db
     */
    public function __construct($db)
    {
        $this->db = $db;
    }

    public function createTables(): void
    {
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `' . DB_PREFIX . 'turmite_invoice` (
                `invoice_id` VARCHAR(20) NOT NULL,
                `order_id` INT NOT NULL,
                `invoice_url` VARCHAR(512) NOT NULL,
                `date_added` DATETIME NOT NULL,
                PRIMARY KEY (`invoice_id`),
                KEY `order_id` (`order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
        );
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `' . DB_PREFIX . 'turmite_event` (
                `turmite_event_id` INT NOT NULL AUTO_INCREMENT,
                `order_id` INT NOT NULL,
                `payment_id` VARCHAR(20) NOT NULL,
                `status` VARCHAR(32) NOT NULL,
                `actually_paid` VARCHAR(80) NOT NULL,
                `pay_amount` VARCHAR(80) NOT NULL,
                `pay_currency` VARCHAR(32) NOT NULL,
                `network` VARCHAR(32) NOT NULL,
                `payin_hash` VARCHAR(128) NOT NULL,
                `payment_updated_at` VARCHAR(32) NOT NULL,
                `action` VARCHAR(16) NOT NULL,
                `note` VARCHAR(16) NOT NULL,
                `mismatch` VARCHAR(64) NOT NULL,
                `applied` TINYINT(1) NOT NULL DEFAULT 0,
                `date_added` DATETIME NOT NULL,
                PRIMARY KEY (`turmite_event_id`),
                UNIQUE KEY `event` (`order_id`, `payment_id`, `status`, `actually_paid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
        );
    }

    public function addInvoice(int $orderId, string $invoiceId, string $invoiceUrl): void
    {
        $this->insert('turmite_invoice', ['invoice_id' => $invoiceId, 'order_id' => (string) $orderId, 'invoice_url' => $invoiceUrl]);
    }

    /**
     * @return array<int, array<string, string>> newest first
     */
    public function getInvoices(int $orderId): array
    {
        return $this->db->query(
            'SELECT * FROM `' . DB_PREFIX . 'turmite_invoice` WHERE `order_id` = ' . $orderId . ' ORDER BY `date_added` DESC, `invoice_id` DESC'
        )->rows;
    }

    /**
     * Saves an event before its change on the order. Call setApplied() after the change.
     */
    public function addEvent(int $orderId, Payment $payment, Decision $decision): int
    {
        $this->insert('turmite_event', [
            'order_id' => (string) $orderId,
            'payment_id' => $payment->id,
            'status' => $payment->status,
            'actually_paid' => $payment->actuallyPaid,
            'pay_amount' => $payment->payAmount,
            'pay_currency' => $payment->payCurrency,
            'network' => $payment->network,
            'payin_hash' => $payment->payinHash,
            'payment_updated_at' => $payment->updatedAt,
            'action' => $decision->action,
            'note' => $decision->note,
            'mismatch' => implode(', ', $decision->mismatch),
        ]);

        return (int) $this->db->getLastId();
    }

    public function setApplied(int $eventId): void
    {
        $this->db->query('UPDATE `' . DB_PREFIX . 'turmite_event` SET `applied` = 1 WHERE `turmite_event_id` = ' . $eventId);
    }

    /**
     * @return array<int, array<string, string>> oldest first
     */
    public function getEvents(int $orderId): array
    {
        return $this->db->query(
            'SELECT * FROM `' . DB_PREFIX . 'turmite_event` WHERE `order_id` = ' . $orderId . ' ORDER BY `turmite_event_id`'
        )->rows;
    }

    /**
     * Runs the task while no other request works on the same order.
     */
    public function locked(int $orderId, callable $task): void
    {
        // MySQL locks have one name space for all databases of the server.
        $name = $this->db->escape('turmite_' . md5(DB_DATABASE . DB_PREFIX) . '_' . $orderId);
        if ((int) $this->db->query("SELECT GET_LOCK('" . $name . "', " . self::LOCK_TIMEOUT . ') AS `locked`')->row['locked'] !== 1) {
            throw new \RuntimeException('Order ' . $orderId . ' is locked by another request.');
        }
        try {
            $task();
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . $name . "')");
        }
    }

    /**
     * @param array<string, string> $row
     */
    private function insert(string $table, array $row): void
    {
        $values = [];
        foreach ($row as $column => $value) {
            $values[] = '`' . $column . "` = '" . $this->db->escape($value) . "'";
        }
        $this->db->query('INSERT INTO `' . DB_PREFIX . $table . '` SET ' . implode(', ', $values) . ', `date_added` = NOW()');
    }
}
