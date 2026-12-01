<?php
namespace Opencart\Admin\Controller\Extension\Payping\Payment;
class Payping extends \Opencart\System\Engine\Controller {
	private string $baseurl = 'https://api.payping.ir/v3';
	private string $refund_baseurl = 'https://api.payping.ir/v1/refund';

	public function index(): void {
		$this->load->language('extension/payping/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
			$this->refund_baseurl = 'https://api.payping.io/v1/refund';
		}

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/payping/payment/payping', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/payping/payment/payping.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment');

		$data['payment_payping_api_key'] = $this->config->get('payment_payping_api_key') ?? '';

		$data['payment_payping_title'] = $this->config->get('payment_payping_title') ?? '';

		$data['payment_payping_ioserver'] = $this->config->get('payment_payping_ioserver');

		$data['payment_payping_refund_enabled'] = $this->config->get('payment_payping_refund_enabled');

		$data['payment_payping_order_status_id'] = $this->config->get('payment_payping_order_status_id') ?? 0;

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['payment_payping_status'] = $this->config->get('payment_payping_status');
		$data['payment_payping_sort_order'] = $this->config->get('payment_payping_sort_order');

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/payping/payment/payping', $data));
	}

	public function save(): void {
		$this->load->language('extension/payping/payment/payping');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!trim($this->request->post['payment_payping_api_key'] ?? '')) {
			$json['error']['api_key'] = $this->language->get('error_api_key');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('payment_payping', $this->request->post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Delete all stored payment data; uninstall deliberately keeps it
	public function purge(): void {
		$this->load->language('extension/payping/payment/payping');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('extension/payping/payment/payping');

			$this->model_extension_payping_payment_payping->purgeData();

			$json['success'] = $this->language->get('text_purge_done');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Core already validates the modify permission before calling these; a
	// nested permission check would read the stale user-group cache
	public function install(): void {
		$this->load->model('extension/payping/payment/payping');

		$this->model_extension_payping_payment_payping->install();
	}

	public function uninstall(): void {
		$this->load->model('extension/payping/payment/payping');

		$this->model_extension_payping_payment_payping->uninstall();
	}

	// Inject the PayPing panel into the admin order info page
	public function eventOrderInfo(&$route, &$args, &$output): void {
		if (empty($this->request->get['order_id']) || !is_string($output) || strpos($output, '<footer id="footer">') === false) {
			return;
		}

		if (!$this->user->hasPermission('access', 'extension/payping/payment/payping')) {
			return;
		}

		$order_id = (int)$this->request->get['order_id'];

		$this->load->model('extension/payping/payment/payping');
		$this->load->model('sale/order');

		$payment = $this->model_extension_payping_payment_payping->getPayment($order_id);

		// Only orders with an active PayPing payment show the panel
		if (!$payment || empty($payment['payment_code'])) {
			return;
		}

		$order_info = $this->model_sale_order->getOrder($order_id);

		if (!$order_info) {
			return;
		}

		$refund_enabled = (bool)$this->config->get('payment_payping_refund_enabled');
		$paid_status = (int)$this->config->get('payment_payping_order_status_id');
		$is_paid = (int)$order_info['order_status_id'] != 0 && (int)$order_info['order_status_id'] == $paid_status;
		$remaining = max(0, (float)$payment['amount'] - (float)$payment['refunded_amount']);

		$token = $this->session->data['user_token'];

		$card  = "\n" . '<div id="payping-panel" class="container-fluid">';
		$card .= '<div class="card mb-3"><div class="card-header"><i class="fa-solid fa-credit-card"></i> ' . sprintf($this->language->get('text_panel_title'), $order_id) . '</div><div class="card-body">';

		$card .= '<div class="row row-cols-1 row-cols-md-3 mb-1">';
		$card .= '<div class="col">' . $this->panelField($this->language->get('text_panel_paycode'), $payment['payment_code']) . '</div>';
		$card .= '<div class="col">' . $this->panelField($this->language->get('text_panel_amount'), number_format((float)$payment['amount']) . ' ' . $this->language->get('text_toman')) . '</div>';
		$card .= '<div class="col">' . $this->panelField($this->language->get('text_panel_refid'), $payment['refid'] !== '' ? $payment['refid'] : '-') . '</div>';
		$card .= '</div>';
		$card .= '<div class="row row-cols-1 row-cols-md-3 mb-1">';
		$card .= '<div class="col">' . $this->panelField($this->language->get('text_panel_card'), $payment['card_number'] !== '' ? $payment['card_number'] : '-') . '</div>';
		$card .= '<div class="col">' . $this->panelField($this->language->get('text_panel_refunded'), number_format((float)$payment['refunded_amount']) . ' ' . $this->language->get('text_toman')) . '</div>';
		$card .= '<div class="col">' . $this->panelField($this->language->get('text_panel_refund_state'), $payment['refund_state_label'] !== '' ? $payment['refund_state_label'] : '-') . '</div>';
		$card .= '</div>';
		$card .= '<div id="payping-message" class="mt-2"></div>';
		$card .= '<div class="mt-2">';
		$card .= '<button type="button" id="button-payping-reverify" class="btn btn-outline-primary btn-sm"' . ($is_paid ? ' disabled' : '') . '><i class="fa-solid fa-rotate"></i> ' . $this->language->get('button_reverify') . '</button> ';
		$card .= '<button type="button" id="button-payping-refund-status" class="btn btn-outline-secondary btn-sm"' . ($refund_enabled ? '' : ' style="display:none"') . '><i class="fa-solid fa-arrows-rotate"></i> ' . $this->language->get('button_refund_status') . '</button> ';
		$card .= '<button type="button" id="button-payping-refund" class="btn btn-outline-danger btn-sm"' . ($refund_enabled && $remaining > 0.005 && $is_paid ? '' : ' disabled') . '><i class="fa-solid fa-rotate-left"></i> ' . $this->language->get('button_refund') . '</button>';
		$card .= '<div class="input-group mt-2" style="max-width:360px' . ($refund_enabled ? '' : ';display:none') . '">';
		$card .= '<input type="text" id="input-payping-refund-amount" class="form-control" placeholder="' . sprintf($this->language->get('text_refund_placeholder'), number_format($remaining)) . '" />';
		$card .= '<span class="input-group-text">' . $this->language->get('text_toman') . '</span>';
		$card .= '<button type="button" id="button-payping-refund-quote" class="btn btn-outline-secondary">' . $this->language->get('button_refund_quote') . '</button>';
		$card .= '</div>';
		$card .= '<div class="form-text">' . sprintf($this->language->get('text_refund_hint'), number_format($remaining)) . '</div>';
$card .= '</div></div></div>';

		$card .= $this->panelScript($order_id, $token);

		$output = str_replace('<footer id="footer">', $card . '<footer id="footer">', $output);
	}

	private function panelField(string $label, string $value): string {
		return '<div class="form-control border rounded" style="min-height:44px"><div class="lead"><strong>' . $label . '</strong><br/><span>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</span></div></div>';
	}

	private function panelScript(int $order_id, string $token): string {
		$base = 'index.php?route=extension/payping/payment/payping.';

		$js_over = addslashes($this->language->get('js_refund_over'));
		$js_fully = addslashes($this->language->get('js_refund_fully'));
		$js_invalid = addslashes($this->language->get('js_refund_invalid'));
		$js_quote_prefix = addslashes($this->language->get('js_refund_quote_prefix'));
		$js_quote_wage = addslashes($this->language->get('js_refund_quote_wage'));
		$js_quote_full = addslashes($this->language->get('js_refund_quote_full'));
		$js_quote_confirm = addslashes($this->language->get('js_refund_quote_confirm'));
		$js_refunded_label = $this->language->get('text_panel_refunded');
		$toman = $this->language->get('text_toman');

		return <<<HTML
<script type="text/javascript"><!--
function paypingShowMessage(message, type) {
  var box = $('#payping-message');
  box.html('<div class="alert alert-' + (type || 'danger') + ' alert-dismissible">' + message + ' <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>');
}

$('#button-payping-reverify').on('click', function() {
  var element = this;
  $(element).prop('disabled', true);
  $.ajax({
    url: '{$base}reverify&user_token={$token}&order_id={$order_id}',
    dataType: 'json',
    success: function(json) {
      $(element).prop('disabled', false);
      paypingShowMessage(json.error ? json.error : json.message, json.error ? 'danger' : 'success');
      if (json.success) {
        setTimeout(function() { location.reload(); }, 1500);
      }
    },
    error: function(xhr, ajaxOptions, thrownError) {
      $(element).prop('disabled', false);
      paypingShowMessage(thrownError);
    }
  });
});

$('#button-payping-refund-quote').on('click', function() {
  var element = this;
  var amount = $('#input-payping-refund-amount').val();
  $(element).prop('disabled', true);
  $.ajax({
    url: '{$base}refundQuote&user_token={$token}&order_id={$order_id}&amount=' + encodeURIComponent(amount),
    dataType: 'json',
    success: function(json) {
      $(element).prop('disabled', false);
      if (json.error) {
        paypingShowMessage(json.error);
        return;
      }
      if (json.fully || json.over) {
        paypingShowMessage(json.entered_label ? '{$js_over}' : '{$js_fully}');
        return;
      }
      if (json.invalid) {
        paypingShowMessage('{$js_invalid}');
        return;
      }
      var text = '{$js_quote_prefix} ' + json.amount + ' {$toman}';
      text += (json.wage !== null && json.wage !== undefined) ? ' | {$js_quote_wage} ' + json.wage : '';
      text += json.full ? ' | {$js_quote_full}' : '';
      text += ' {$js_quote_confirm}';
      if (window.confirm(text)) {
        $.ajax({
          url: '{$base}refund&user_token={$token}&order_id={$order_id}&amount=' + encodeURIComponent(amount),
          dataType: 'json',
          success: function(result) {
            paypingShowMessage(result.error ? result.error : result.message, result.error ? 'danger' : 'success');
            if (result.success) {
              setTimeout(function() { location.reload(); }, 2000);
            }
          }
        });
      }
    }
  });
});

$('#button-payping-refund-status').on('click', function() {
  var element = this;
  $(element).prop('disabled', true);
  $.ajax({
    url: '{$base}refundStatus&user_token={$token}&order_id={$order_id}',
    dataType: 'json',
    success: function(json) {
      $(element).prop('disabled', false);
      paypingShowMessage(json.error ? json.error : json.message, json.error ? 'danger' : 'success');
      if (json.panel) {
        $('#payping-panel').find('.lead strong:contains({$js_refunded_label})').siblings('span').text(json.panel.refunded + ' {$toman}');
      }
    }
  });
});
//--></script>
HTML;
	}

	// Summary data for the injected order panel
	public function paymentInfo(): void {
		$this->load->language('extension/payping/payment/payping');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);

		if (!$json) {
			$this->load->model('extension/payping/payment/payping');

			$payment = $this->model_extension_payping_payment_payping->getPayment($order_id);

			if ($payment) {
				$json['payment'] = [
					'payment_code' => $payment['payment_code'],
					'amount'       => number_format((float)$payment['amount']),
					'refid'        => $payment['refid'],
					'card_number'  => $payment['card_number'],
					'refunded'     => number_format((float)$payment['refunded_amount']),
					'remaining'    => number_format(max(0, (float)$payment['amount'] - (float)$payment['refunded_amount']))
				];
			} else {
				$json['error'] = $this->language->get('error_no_payment_row');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Re-run the verification of an unpaid order from the admin panel
	public function reverify(): void {
		$this->load->language('extension/payping/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
			$this->refund_baseurl = 'https://api.payping.io/v1/refund';
		}

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);

		if (!$json) {
			$this->load->model('extension/payping/payment/payping');
			$this->load->model('sale/order');

			$payment = $this->model_extension_payping_payment_payping->getPayment($order_id);

			if (!$payment || empty($payment['payment_code'])) {
				$json['error'] = $this->language->get('error_no_payment_row');
			}

			$order_info = $this->model_sale_order->getOrder($order_id);

			if (!$json && !$order_info) {
				$json['error'] = $this->language->get('error_order_not_found');
			}

			$paid_status = (int)$this->config->get('payment_payping_order_status_id');

			// Already paid: nothing to reverify
			if (!$json && (int)$order_info['order_status_id'] == $paid_status && $paid_status) {
				$json['success'] = true;
				$json['message'] = $this->language->get('text_already_paid');

				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput(json_encode($json));

				return;
			}

			// A refunded payment is never re-verified
			if (!$json && $payment['refund_code'] !== '') {
				$json['error'] = $this->language->get('error_refunded_payment');
			}

			$payment_code = $payment['payment_code'];
			$refid = $payment['refid'];

			if (!$json && (!$payment_code || !$refid)) {
				$json['error'] = $this->language->get('error_reverify_data');
			}

			if (!$json && !$this->model_extension_payping_payment_payping->acquireLock($order_id)) {
				$json['error'] = $this->language->get('error_verify_in_progress');
			}

			if (!$json) {
				$result = $this->callVerify($order_id, $payment_code, $refid, (int)$payment['amount']);

				$json = $this->finishReverify($order_id, $order_info, $payment, $result);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function callVerify(int $order_id, string $payment_code, string $refid, int $amount): array {
		$data_verify = [
			'paymentRefId' => $refid,
			'paymentCode'  => $payment_code,
			'amount'       => $amount
		];

		$response = $this->sendRequest($this->baseurl . '/pay/verify', $data_verify);

		// The gateway may answer 202 or 502 while verification is processing; retry
		$attempts = 0;

		while (!$response['error'] && in_array($response['http_code'], [202, 502]) && $attempts < 2) {
			$attempts++;

			sleep(3);

			$response = $this->sendRequest($this->baseurl . '/pay/verify', $data_verify);
		}

		return $response;
	}

	// Complete the admin re-verification from a verify API result
	private function finishReverify(int $order_id, array $order_info, array $payment, array $response): array {
		$this->load->language('extension/payping/payment/payping');

		$json = [];

		if ($response['error']) {
			$this->model_extension_payping_payment_payping->releaseLock($order_id);

			$json['error'] = sprintf($this->language->get('error_cant_connect'), $response['error']);

			return $json;
		}

		$http = $response['http_code'];

		if ($http == 409) {
			// 409 with metaData code 110 means the payment was already verified before
			$body = json_decode($response['body'], true);
			$meta = $body['metaData']['message'] ?? [];

			if (isset($body['metaData']['code'], $meta) && (int)$body['metaData']['code'] === 110 && is_array($meta)) {
				$this->completeReverify($order_id, $order_info, (string)($meta['paymentRefId'] ?? ''), $this->language->get('log_duplicate'));

				$json['success'] = true;
				$json['message'] = $this->language->get('text_reverify_duplicate_ok');

				return $json;
			}

			$this->model_extension_payping_payment_payping->releaseLock($order_id);

			$json['error'] = $this->getErrorDetails($response);

			return $json;
		}

		if ($http == 200) {
			$body = json_decode($response['body'], true);

			// Bind the verified payment to this order: stored code, amount and clientRefId
			if (!isset($body['code']) || $body['code'] !== $payment['payment_code'] || (isset($body['clientRefId']) && (string)$body['clientRefId'] !== (string)$order_id)) {
				$this->model_extension_payping_payment_payping->releaseLock($order_id);

				$json['error'] = $this->language->get('error_payment_code_mismatch');

				return $json;
			}

			$amount_verified = isset($body['amount']) ? (int)$body['amount'] : 0;

			if ($amount_verified != (int)$payment['amount']) {
				$this->model_extension_payping_payment_payping->releaseLock($order_id);

				$json['error'] = sprintf($this->language->get('error_amount_mismatch'), number_format($amount_verified), number_format((int)$payment['amount']));

				$this->logOrderEvent($order_id, $order_info, sprintf($this->language->get('log_verify_error'), $json['error']));

				return $json;
			}

			$this->model_extension_payping_payment_payping->editPayment($order_id, [
				'refid'        => (string)($body['paymentRefId'] ?? ''),
				'card_number'  => (string)($body['cardNumber'] ?? ''),
				'card_hash_pan' => (string)($body['cardHashPan'] ?? '')
			]);

			$this->completeReverify($order_id, $order_info, (string)($body['paymentRefId'] ?? ''), sprintf($this->language->get('log_verified'), $body['paymentRefId'] ?? '', $body['cardNumber'] ?? '-'));

			$json['success'] = true;
			$json['message'] = $this->language->get('text_reverify_ok');

			return $json;
		}

		$this->model_extension_payping_payment_payping->releaseLock($order_id);

		if ($http == 400) {
			$json['error'] = sprintf($this->language->get('error_transaction_failed'), $this->getErrorDetails($response));
		} elseif (in_array($http, [202, 502])) {
			$json['error'] = $this->language->get('error_payment_processing');
		} else {
			$json['error'] = sprintf($this->language->get('error_transaction_failed'), $this->checkState($http) . ' (' . $http . ')');
		}

		return $json;
	}

	// Mark an order paid from the admin re-verification and log the event
	private function completeReverify(int $order_id, array $order_info, string $refid, string $log_message): void {
		$paid_status = (int)$this->config->get('payment_payping_order_status_id');

		if ((int)$order_info['order_status_id'] != $paid_status) {
			$comment = sprintf($this->language->get('history_admin_verified'), $refid);

			// Go through a catalog store instance so the paid transition gets
			// the full OpenCart semantics (stock, coupon, customer notification)
			$this->load->model('setting/store');

			$store = $this->model_setting_store->createStoreInstance((int)$order_info['store_id'], $order_info['language'], '');

			$store->load->model('checkout/order');

			$store->model_checkout_order->addHistory($order_id, $paid_status, $comment, true);
		}

		$this->logOrderEvent($order_id, $order_info, $log_message);
	}

	// Amount and wage preview for the refund confirmation dialog
	public function refundQuote(): void {
		$this->load->language('extension/payping/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
			$this->refund_baseurl = 'https://api.payping.io/v1/refund';
		}

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json && !$this->config->get('payment_payping_refund_enabled')) {
			$json['error'] = $this->language->get('error_refund_disabled');
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$amount_input = isset($this->request->get['amount']) ? trim($this->request->get['amount']) : '';

		if (!$json) {
			$this->load->model('extension/payping/payment/payping');

			$payment = $this->model_extension_payping_payment_payping->getPayment($order_id);

			if (!$payment || empty($payment['payment_code'])) {
				$json['error'] = $this->language->get('error_no_payment_row');
			}
		}

		if (!$json) {
			$this->load->model('sale/order');

			$order_info = $this->model_sale_order->getOrder($order_id);

			if (!$order_info) {
				$json['error'] = $this->language->get('error_order_not_found');
			}
		}

		if (!$json) {
			$paid = (float)$payment['amount'];
			$refunded = (float)$payment['refunded_amount'];
			$remaining = max(0, $paid - $refunded);

			$json['total_label'] = number_format($paid) . ' ' . $this->language->get('text_toman');
			$json['remaining_label'] = number_format($remaining) . ' ' . $this->language->get('text_toman');
			$json['fully'] = $remaining <= 0.005;

			// Mirrors the gateway contract: an omitted amount means the WHOLE
			// payment back, so the dialog always works with explicit numbers
			if ($json['fully']) {
				$json['over'] = true;
			} elseif ($amount_input === '') {
				$json['invalid'] = true;
				$json['empty'] = true;
			} elseif ((float)$amount_input <= 0) {
				$json['invalid'] = true;
			} elseif ((float)$amount_input > $remaining + 0.005) {
				$json['over'] = true;
				$json['entered_label'] = number_format((float)$amount_input) . ' ' . $this->language->get('text_toman');
			} else {
				// The last chunk of a partially refunded order is a full refund too
				$is_full = (float)$amount_input >= $remaining - 0.005;

				$config = $this->fetchRefundConfig();

				$wage = null;

				if ($config && isset($config['wageValue'])) {
					if (1 === (int)$config['wageType']) {
						$wage = (float)$amount_input * (float)$config['wageValue'] / 100;

						if (!empty($config['minPercentageWage'])) {
							$wage = max($wage, (float)$config['minPercentageWage']);
						}

						if (!empty($config['maxPercentageWage'])) {
							$wage = min($wage, (float)$config['maxPercentageWage']);
						}
					} else {
						$wage = (float)$config['wageValue'];
					}
				}

				$json['over'] = false;
				$json['full'] = $is_full;
				$json['amount'] = (int)round((float)$amount_input);
				$json['wage'] = $wage === null ? null : (int)round($wage);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Create a refund through the PayPing refund service
	public function refund(): void {
		$this->load->language('extension/payping/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
			$this->refund_baseurl = 'https://api.payping.io/v1/refund';
		}

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json && !$this->config->get('payment_payping_refund_enabled')) {
			$json['error'] = $this->language->get('error_refund_disabled');
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$amount_input = isset($this->request->get['amount']) ? trim($this->request->get['amount']) : '';

		if (!$json) {
			$this->load->model('extension/payping/payment/payping');
			$this->load->model('sale/order');

			$payment = $this->model_extension_payping_payment_payping->getPayment($order_id);

			if (!$payment || empty($payment['payment_code'])) {
				$json['error'] = $this->language->get('error_no_payment_row');
			}

			$order_info = $this->model_sale_order->getOrder($order_id);

			if (!$json && !$order_info) {
				$json['error'] = $this->language->get('error_order_not_found');
			}
		}

		if (!$json) {
			// The refund is bounded by the amount actually paid at the gateway
			$paid = (float)$payment['amount'];
			$refunded = (float)$payment['refunded_amount'];
			$remaining = max(0, $paid - $refunded);

			// A zero or negative refund must never reach the gateway; an
			// omitted amount means the WHOLE payment back, so the amount is
			// always sent explicitly, exactly like the WooCommerce version
			if ($remaining <= 0.005) {
				$json['error'] = $this->language->get('error_refund_fully');
			} elseif ($amount_input === '' || (float)$amount_input <= 0) {
				$json['error'] = $this->language->get('error_refund_amount');
			} elseif ((float)$amount_input > $remaining + 0.005) {
				$json['error'] = sprintf($this->language->get('error_refund_over'), number_format((float)$amount_input));
			}
		}

		if (!$json) {
			$is_full = (float)$amount_input >= $remaining - 0.005;
			$refund_amount = (int)round((float)$amount_input);

			$data = [
				'paymentCode' => $payment['payment_code'],
				'amount'      => $refund_amount,
				'wagePayer'   => 2
			];

			$response = $this->sendRequest($this->refund_baseurl . '/Create', $data);

			if ($response['error']) {
				$json['error'] = sprintf($this->language->get('error_cant_connect'), $response['error']);
			} elseif ((int)$response['http_code'] === 401) {
				$json['error'] = $this->language->get('error_refund_unauthorized');
			} elseif ((int)$response['http_code'] === 403) {
				$json['error'] = $this->language->get('error_refund_forbidden');
			} elseif ($response['http_code'] != 200) {
				$json['error'] = $this->getErrorDetails($response);
			} else {
				$body = json_decode($response['body'], true);

				$refund_code = isset($body['code']) ? (string)$body['code'] : '';

				// The wallet balance just changed; nothing cached to keep
				$refunded_total = min($paid, $refunded + $refund_amount);

				$this->model_extension_payping_payment_payping->editPayment($order_id, [
					'refunded_amount' => $refunded_total,
					'refund_code'     => $refund_code,
					'refund_state'    => 0,
					'refund_state_label' => ''
				]);

				$event = sprintf($this->language->get('log_refund_created'), $is_full ? $this->language->get('text_refund_full') : $this->language->get('text_refund_partial'), number_format($refund_amount));

				if (!empty($body['isPendingRecharge'])) {
					$event .= ' | ' . $this->language->get('text_pending_recharge');
				}

				$this->logOrderEvent($order_id, $order_info, $event);

				$json['success'] = true;
				$json['message'] = sprintf($this->language->get('text_refund_created'), number_format($refund_amount));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Refresh the refund state of an order from the refund service
	public function refundStatus(): void {
		$this->load->language('extension/payping/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
			$this->refund_baseurl = 'https://api.payping.io/v1/refund';
		}

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);

		if (!$json) {
			$this->load->model('extension/payping/payment/payping');
			$this->load->model('sale/order');

			$payment = $this->model_extension_payping_payment_payping->getPayment($order_id);

			if (!$payment || empty($payment['payment_code'])) {
				$json['error'] = $this->language->get('error_no_payment_row');
			}

			$order_info = $this->model_sale_order->getOrder($order_id);

			if (!$json && !$order_info) {
				$json['error'] = $this->language->get('error_order_not_found');
			}
		}

		if (!$json) {
			$response = $this->sendRequest($this->refund_baseurl . '/LatestByPaymentCode/' . rawurlencode($payment['payment_code']), [], 'GET');

			if (!$response['error'] && (int)$response['http_code'] === 200) {
				$body = json_decode($response['body'], true);

				$snapshot = [
					'refund_state'         => isset($body['state']) ? (int)$body['state'] : 0,
					'refund_state_label'   => isset($body['localizedState']) ? (string)$body['localizedState'] : '',
					'refund_wage'          => isset($body['refundWage']) ? (float)$body['refundWage'] : 0,
					'refund_bank_tracking' => isset($body['bankTrackingCode']) ? (string)$body['bankTrackingCode'] : '',
					'refund_success_date'  => isset($body['successDateTime']) ? (string)$body['successDateTime'] : ''
				];

				$state_changed = (int)$payment['refund_state'] !== $snapshot['refund_state'];

				$this->model_extension_payping_payment_payping->editPayment($order_id, $snapshot);

				// Only log real transitions, not repeated checks; state 5 is the error state
				if ($state_changed && $snapshot['refund_state'] !== 0) {
					$event = sprintf($this->language->get('log_refund_state'), $snapshot['refund_state_label'] !== '' ? $snapshot['refund_state_label'] : $snapshot['refund_state'], number_format((float)($body['refundAmount'] ?? 0)));

					$this->logOrderEvent($order_id, $order_info, $event);
				}

				$json['success'] = true;
				$json['message'] = sprintf($this->language->get('text_refund_state'), $snapshot['refund_state_label'] !== '' ? $snapshot['refund_state_label'] : $snapshot['refund_state'], number_format((float)($body['refundAmount'] ?? 0)));

				if ($snapshot['refund_bank_tracking'] !== '') {
					$json['message'] .= sprintf($this->language->get('text_bank_tracking'), $snapshot['refund_bank_tracking']);
				}

				$json['panel'] = $this->paymentPanelData($order_id, $order_info);
			} elseif ($response['error']) {
				$json['error'] = sprintf($this->language->get('error_cant_connect'), $response['error']);
			} else {
				$json['error'] = sprintf($this->language->get('error_transaction_failed'), $this->getErrorDetails($response));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Refreshed panel values the JS writes back into the page
	private function paymentPanelData(int $order_id, array $order_info): array {
		$this->load->model('extension/payping/payment/payping');

		$payment = $this->model_extension_payping_payment_payping->getPayment($order_id);

		return [
			'refunded'  => number_format((float)($payment['refunded_amount'] ?? 0)),
			'remaining' => number_format(max(0, (float)($payment['amount'] ?? 0) - (float)($payment['refunded_amount'] ?? 0))),
			'state'     => $payment['refund_state_label'] ?? ''
		];
	}

	// Readiness check behind the settings switch: verifies the token can
	// reach the refund service, initializes it on first use, reports balance
	public function refundService(): void {
		$this->load->language('extension/payping/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
			$this->refund_baseurl = 'https://api.payping.io/v1/refund';
		}

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/payping/payment/payping')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$config_response = $this->sendRequest($this->refund_baseurl . '/UserConfiguration', [], 'GET');

			if ($config_response['error']) {
				$json['state'] = 'error';
				$json['message'] = sprintf($this->language->get('error_cant_connect'), $config_response['error']);
			} elseif ((int)$config_response['http_code'] === 401) {
				$json['state'] = 'unauthorized';
				$json['message'] = $this->language->get('error_refund_unauthorized');
			} elseif ((int)$config_response['http_code'] === 403) {
				$json['state'] = 'forbidden';
				$json['message'] = $this->language->get('error_refund_forbidden');
			} elseif ($config_response['http_code'] != 200) {
				$json['state'] = 'error';
				$json['message'] = $this->getErrorDetails($config_response);
			} else {
				$body = json_decode($config_response['body'], true);

				// First use of the refund service by this merchant
				if (empty($body['userInitializationType'])) {
					$init = $this->sendRequest($this->refund_baseurl . '/InitializeUser', []);

					if ($init['error'] || $init['http_code'] != 200) {
						$json['state'] = 'error';
						$json['message'] = $this->language->get('error_refund_initialize') . (!$init['error'] ? ': ' . $this->getErrorDetails($init) : '');
					}
				}

				if (!isset($json['state'])) {
					$json['state'] = 'ok';
					$json['message'] = $this->language->get('text_refund_service_ok');

					$balance = $this->sendRequest($this->refund_baseurl . '/Balance', [], 'GET');

					if (!$balance['error'] && $balance['http_code'] == 200) {
						$bbody = json_decode($balance['body'], true);
						$json['balance'] = number_format((float)($bbody['accessibleBalance'] ?? 0)) . ' ' . $this->language->get('text_toman');
					}

					if (isset($body['wageValue'])) {
						$json['wage'] = 1 === (int)($body['wageType'] ?? 0)
							? number_format((float)$body['wageValue']) . '%'
							: number_format((float)$body['wageValue']) . ' ' . $this->language->get('text_toman');
					}
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// Live wage tariff for the quote dialog
	private function fetchRefundConfig(): ?array {
		$config_response = $this->sendRequest($this->refund_baseurl . '/UserConfiguration', [], 'GET');

		if ($config_response['error'] || $config_response['http_code'] != 200) {
			return null;
		}

		$body = json_decode($config_response['body'], true);

		if (!is_array($body)) {
			return null;
		}

		return [
			'wageType'          => isset($body['wageType']) ? (int)$body['wageType'] : 0,
			'wageValue'         => isset($body['wageValue']) ? (float)$body['wageValue'] : 0,
			'minPercentageWage' => isset($body['minPercentageWage']) ? (float)$body['minPercentageWage'] : null,
			'maxPercentageWage' => isset($body['maxPercentageWage']) ? (float)$body['maxPercentageWage'] : null
		];
	}

	// Order note without changing the order status, visible in the admin order history
	private function logOrderEvent(int $order_id, array $order_info, string $message): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET `order_id` = '" . (int)$order_id . "', `order_status_id` = '" . (int)$order_info['order_status_id'] . "', `comment` = '" . $this->db->escape($message) . "', `notify` = 0, `date_added` = NOW()");
	}

	private function sendRequest(string $url, array $data = [], string $method = 'POST'): array {
		$curl = curl_init();

		$headers = [
			'accept: application/json',
			'authorization: Bearer ' . $this->config->get('payment_payping_api_key'),
			'cache-control: no-cache',
			'content-type: application/json',
			'X-Platform: OpenCart',
			'X-Platform-Version: 2.0.0'
		];

		$options = [
			CURLOPT_URL            => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_ENCODING       => '',
			CURLOPT_MAXREDIRS      => 10,
			CURLOPT_TIMEOUT        => 45,
			CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => $headers
		];

		if ($method === 'POST' && $data) {
			$options[CURLOPT_POSTFIELDS] = json_encode($data);
		}

		curl_setopt_array($curl, $options);

		$raw = curl_exec($curl);
		$error = curl_error($curl);

		$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
		$http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

		curl_close($curl);

		$response_headers = [];

		if (is_string($raw) && $header_size > 0) {
			foreach (preg_split('/\r?\n/', substr($raw, 0, $header_size)) as $line) {
				if (strpos($line, ':') !== false) {
					[$name, $value] = explode(':', $line, 2);

					$response_headers[strtolower(trim($name))] = trim($value);
				}
			}
		}

		$body = is_string($raw) ? substr($raw, (int)$header_size) : '';

		$trace_id = '';

		$body_json = json_decode((string)$body, true);

		if (is_array($body_json) && !empty($body_json['paypingTraceId'])) {
			$trace_id = (string)$body_json['paypingTraceId'];
		}

		return [
			'body'       => $body,
			'error'      => $error,
			'http_code'  => $http_code,
			'request_id' => $response_headers['x-paypingrequest-id'] ?? '',
			'trace_id'   => $trace_id
		];
	}

	// PayPing replies with RFC 7807 problem+json errors; the message for the
	// merchant sits in metaData.errors, unknown payloads fall back to the raw
	// body or a generic message. Trace/request ids are appended for support.
	private function getErrorDetails(array $response): string {
		$data = json_decode((string)$response['body'], true);

		$messages = [];

		if (is_array($data)) {
			foreach ($data['metaData']['errors'] ?? [] as $error) {
				if (!empty($error['message'])) {
					$messages[] = $error['message'];
				}
			}

			if (!$messages && !empty($data['detail'])) {
				$messages[] = $data['detail'];
			}
		}

		if (!$messages) {
			$raw = trim(strip_tags((string)$response['body']));

			$messages[] = ($raw !== '' && mb_strlen($raw) <= 200) ? $raw : sprintf($this->language->get('error_unknown'), $response['http_code']);
		}

		$message = implode(' | ', array_map('htmlspecialchars', $messages));

		$error_code = (int)($data['metaData']['code'] ?? 0);

		if ($error_code) {
			$message .= sprintf($this->language->get('text_error_code'), $error_code);
		}

		if (!empty($response['trace_id'])) {
			$message .= sprintf($this->language->get('text_trace_id'), $response['trace_id']);
		} elseif (!empty($response['request_id'])) {
			$message .= sprintf($this->language->get('text_request_id'), $response['request_id']);
		}

		return $message;
	}

	private function checkState($status) {
		$key = 'error_status_' . $status;

		$text = $this->language->get($key);

		if ($text != $key) {
			return $text;
		}

		return $this->language->get('error_status_undefined');
	}
}
