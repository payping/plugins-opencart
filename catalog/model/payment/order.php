<?php
namespace Opencart\Catalog\Model\Extension\Payping\Payment;

// Persistent per-order gateway state: payment code, amount, reference id and
// card data. The row also carries the verify lock (lock_date) so two browser
// tabs cannot complete the same order at the same time.
class Order extends \Opencart\System\Engine\Model {
	public function getPayment(int $order_id): array {
		// A failed query (e.g. table not yet created) returns a bool; never
		// let it break the checkout or the order page
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "payping_order` WHERE `order_id` = '" . (int)$order_id . "'");

		if (isset($query->row)) {
			return $query->row;
		}

		return [];
	}

	// File-only upgrades never re-run the admin installer, so the schema is
	// healed lazily before the first write
	private function ensureSchema(): void {
		static $ready = false;

		if ($ready) {
			return;
		}

		$query = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "payping_order` LIKE 'return_token'");

		if (!isset($query->num_rows) || !$query->num_rows) {
			$this->db->query("ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `return_token` VARCHAR(64) NOT NULL DEFAULT ''");
		}

		$ready = true;
	}

	public function addPayment(int $order_id, string $payment_code, int $amount, string $return_token): void {
		$this->ensureSchema();

		$this->db->query("INSERT INTO `" . DB_PREFIX . "payping_order` SET `order_id` = '" . (int)$order_id . "', `payment_code` = '" . $this->db->escape($payment_code) . "', `amount` = '" . (int)$amount . "', `return_token` = '" . $this->db->escape($return_token) . "', `date_added` = NOW(), `date_modified` = NOW() ON DUPLICATE KEY UPDATE `payment_code` = '" . $this->db->escape($payment_code) . "', `amount` = '" . (int)$amount . "', `return_token` = '" . $this->db->escape($return_token) . "', `date_modified` = NOW()");
	}

	public function editPayment(int $order_id, array $data): void {
		$fields = [];

		$allowed = [
			'refid'         => 'escape',
			'card_number'   => 'escape',
			'card_hash_pan' => 'escape'
		];

		foreach ($allowed as $key => $type) {
			if (array_key_exists($key, $data)) {
				$fields[] = "`" . $key . "` = '" . $this->db->escape((string)$data[$key]) . "'";
			}
		}

		if (!$fields) {
			return;
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET " . implode(', ', $fields) . ", `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "'");
	}

	public function invalidatePayment(int $order_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET `payment_code` = '', `amount` = '0', `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "'");
	}

	// Acquire a 2 minute verify lock; returns false when another request holds it
	public function acquireLock(int $order_id): bool {
		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET `lock_date` = NOW(), `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "' AND (`lock_date` IS NULL OR `lock_date` < (NOW() - INTERVAL 2 MINUTE))");

		return (bool)$this->db->countAffected();
	}

	public function releaseLock(int $order_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET `lock_date` = NULL, `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "'");
	}
}
