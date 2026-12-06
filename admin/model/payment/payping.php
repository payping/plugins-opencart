<?php
namespace Opencart\Admin\Model\Extension\Payping\Payment;

class Payping extends \Opencart\System\Engine\Model {
	public function install(): void {
		// Persistent per-order gateway state: payment code, amount, gateway
		// reference, card data, refund tracking and the verify lock.
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "payping_order` (
			`order_id` INT(11) NOT NULL,
			`payment_code` VARCHAR(64) NOT NULL DEFAULT '',
			`amount` INT(11) NOT NULL DEFAULT 0,
			`refid` VARCHAR(64) NOT NULL DEFAULT '',
			`card_number` VARCHAR(64) NOT NULL DEFAULT '',
			`card_hash_pan` VARCHAR(128) NOT NULL DEFAULT '',
			`refunded_amount` DECIMAL(15,4) NOT NULL DEFAULT 0,
			`refund_code` VARCHAR(64) NOT NULL DEFAULT '',
			`refund_state` INT(11) NOT NULL DEFAULT 0,
			`refund_state_label` VARCHAR(255) NOT NULL DEFAULT '',
			`refund_wage` DECIMAL(15,4) NOT NULL DEFAULT 0,
			`refund_bank_tracking` VARCHAR(64) NOT NULL DEFAULT '',
			`refund_success_date` VARCHAR(64) NOT NULL DEFAULT '',
			`return_token` VARCHAR(64) NOT NULL DEFAULT '',
			`lock_date` DATETIME DEFAULT NULL,
			`date_added` DATETIME NOT NULL,
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`order_id`)
		) ENGINE=InnoDB");

		// Upgrade older installs created before the refund columns existed
		$upgrade = [
			'refunded_amount'      => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `refunded_amount` DECIMAL(15,4) NOT NULL DEFAULT 0",
			'refund_code'          => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `refund_code` VARCHAR(64) NOT NULL DEFAULT ''",
			'refund_state'         => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `refund_state` INT(11) NOT NULL DEFAULT 0",
			'refund_state_label'   => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `refund_state_label` VARCHAR(255) NOT NULL DEFAULT ''",
			'refund_wage'          => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `refund_wage` DECIMAL(15,4) NOT NULL DEFAULT 0",
			'refund_bank_tracking' => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `refund_bank_tracking` VARCHAR(64) NOT NULL DEFAULT ''",
			'refund_success_date'  => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `refund_success_date` VARCHAR(64) NOT NULL DEFAULT ''",
			'return_token'         => "ALTER TABLE `" . DB_PREFIX . "payping_order` ADD COLUMN `return_token` VARCHAR(64) NOT NULL DEFAULT ''",
		];

		foreach ($upgrade as $column => $sql) {
			$query = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "payping_order` LIKE '" . $column . "'");

			if (!$query->num_rows) {
				$this->db->query($sql);
			}
		}

		// Inject the PayPing panel into the admin order info page
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('payping');

		$this->model_setting_event->addEvent([
			'code'        => 'payping',
			'description' => 'PayPing order panel',
			'trigger'     => 'admin/controller/sale/order.info/after',
			'action'      => 'extension/payping/payment/payping.eventOrderInfo',
			'status'      => 1,
			'sort_order'  => 1
		]);
	}

	// Uninstall keeps the payment data so the extension can be disabled and
	// re-enabled later without losing history; only the event is removed
	// because the controller files are gone. Real deletion happens through
	// purgeData() from the settings page.
	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('payping');
	}

	public function purgeData(): void {
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "payping_order`");
	}

	public function getPayment(int $order_id): array {
		// A failed query (e.g. table not yet created) returns a bool; never
		// let it break the checkout or the order page
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "payping_order` WHERE `order_id` = '" . (int)$order_id . "'");

		if (isset($query->row)) {
			return $query->row;
		}

		return [];
	}

	public function addPayment(int $order_id, string $payment_code, int $amount, string $return_token = ''): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "payping_order` SET `order_id` = '" . (int)$order_id . "', `payment_code` = '" . $this->db->escape($payment_code) . "', `amount` = '" . (int)$amount . "', `return_token` = '" . $this->db->escape($return_token) . "', `date_added` = NOW(), `date_modified` = NOW() ON DUPLICATE KEY UPDATE `payment_code` = '" . $this->db->escape($payment_code) . "', `amount` = '" . (int)$amount . "', `return_token` = '" . $this->db->escape($return_token) . "', `date_modified` = NOW()");
	}

	public function editPayment(int $order_id, array $data): void {
		$allowed = [
			'refid'                => true,
			'card_number'          => true,
			'card_hash_pan'        => true,
			'refunded_amount'      => false,
			'refund_code'          => true,
			'refund_state'         => false,
			'refund_state_label'   => true,
			'refund_wage'          => false,
			'refund_bank_tracking' => true,
			'refund_success_date'  => true
		];

		$fields = [];

		foreach ($allowed as $key => $escape) {
			if (array_key_exists($key, $data)) {
				$fields[] = "`" . $key . "` = '" . ($escape ? $this->db->escape((string)$data[$key]) : (float)$data[$key]) . "'";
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
