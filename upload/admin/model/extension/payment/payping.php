<?php
class ModelExtensionPaymentPayping extends Model {
	public function install() {
		// Persistent per-order gateway state: payment code, amount, gateway
		// reference, card data and the verify lock.
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "payping_order` (
			`order_id` INT(11) NOT NULL,
			`payment_code` VARCHAR(64) NOT NULL DEFAULT '',
			`amount` INT(11) NOT NULL DEFAULT 0,
			`refid` VARCHAR(64) NOT NULL DEFAULT '',
			`card_number` VARCHAR(64) NOT NULL DEFAULT '',
			`card_hash_pan` VARCHAR(128) NOT NULL DEFAULT '',
			`lock_date` DATETIME DEFAULT NULL,
			`date_added` DATETIME NOT NULL,
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`order_id`)
		) ENGINE=InnoDB");
	}

	// Uninstall keeps the payment data so the extension can be disabled and
	// re-enabled later without losing history; the settings rows are removed
	// by the store core itself. Real deletion happens through purgeData().
	public function uninstall() {
	}

	public function purgeData() {
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "payping_order`");
	}
}
