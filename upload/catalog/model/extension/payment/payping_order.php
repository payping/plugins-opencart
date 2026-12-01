<?php
// Persistent per-order gateway state: payment code, amount, reference id and
// card data. The row also carries the verify lock (lock_date) so two browser
// tabs cannot complete the same order at the same time.
class ModelExtensionPaymentPaypingOrder extends Model {
	public function getPayment($order_id) {
		// A failed query (e.g. table not yet created) returns a bool; never
		// let it break the checkout
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "payping_order` WHERE `order_id` = '" . (int)$order_id . "'");

		if (isset($query->row) && is_array($query->row)) {
			return $query->row;
		}

		return array();
	}

	public function addPayment($order_id, $payment_code, $amount) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "payping_order` SET `order_id` = '" . (int)$order_id . "', `payment_code` = '" . $this->db->escape($payment_code) . "', `amount` = '" . (int)$amount . "', `date_added` = NOW(), `date_modified` = NOW() ON DUPLICATE KEY UPDATE `payment_code` = '" . $this->db->escape($payment_code) . "', `amount` = '" . (int)$amount . "', `date_modified` = NOW()");
	}

	public function editPayment($order_id, $data) {
		$allowed = array('refid', 'card_number', 'card_hash_pan');

		$fields = array();

		foreach ($allowed as $key) {
			if (array_key_exists($key, $data)) {
				$fields[] = "`" . $key . "` = '" . $this->db->escape((string)$data[$key]) . "'";
			}
		}

		if (!$fields) {
			return;
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET " . implode(', ', $fields) . ", `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "'");
	}

	public function invalidatePayment($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET `payment_code` = '', `amount` = '0', `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "'");
	}

	// Acquire a 2 minute verify lock; returns false when another request holds it
	public function acquireLock($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET `lock_date` = NOW(), `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "' AND (`lock_date` IS NULL OR `lock_date` < (NOW() - INTERVAL 2 MINUTE))");

		return (bool)$this->db->countAffected();
	}

	public function releaseLock($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . "payping_order` SET `lock_date` = NULL, `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "'");
	}
}
