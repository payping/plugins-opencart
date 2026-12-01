<?php
class ControllerExtensionPaymentPayping extends Controller {
	private $baseurl = 'https://api.payping.ir/v3';

	public function index() {
		$this->load->language('extension/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
		}

		$data = array(
			'text_title'    => $this->language->get('text_title'),
			'text_loading'  => $this->language->get('text_loading'),
			'button_confirm' => $this->language->get('button_confirm')
		);

		return $this->load->view('extension/payment/payping', $data);
	}

	public function confirm() {
		$this->load->language('extension/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
		}

		$json = array();

		if (!isset($this->session->data['order_id'])) {
			$json['error'] = $this->language->get('error_order');
		}

		if (!isset($this->session->data['payment_method']['code']) || $this->session->data['payment_method']['code'] != 'payping') {
			$json['error'] = $this->language->get('error_payment_method');
		}

		if (!$json) {
			$this->load->model('checkout/order');
			$this->load->model('extension/payment/payping_order');

			$order_id = (int)$this->session->data['order_id'];

			$order_info = $this->model_checkout_order->getOrder($order_id);

			if (!$order_info) {
				$json['error'] = $this->language->get('error_order');
			} elseif ((int)$order_info['order_status_id'] != 0) {
				// Block a second payment attempt for an order that is already processed
				$json['error'] = $this->language->get('error_order_paid');
			} else {
				$amount = $this->getAmount($order_info);

				$payment = $this->model_extension_payment_payping_order->getPayment($order_id);

				// Reuse the stored payment code unless the order total changed
				// since the payment was created
				if (!empty($payment['payment_code'])) {
					$stored_amount = (int)$payment['amount'];

					if (!$stored_amount || $stored_amount == $amount) {
						$json['redirect'] = $this->baseurl . '/pay/start/' . $payment['payment_code'];

						$this->response->addHeader('Content-Type: application/json');
						$this->response->setOutput(json_encode($json));

						return;
					}

					$this->model_extension_payment_payping_order->invalidatePayment($order_id);

					$this->logEvent($order_id, $order_info, sprintf($this->language->get('log_amount_changed'), number_format($stored_amount), number_format($amount)));
				}

				$dataSend = array(
					'amount'        => $amount,
					'returnUrl'     => $this->url->link('extension/payment/payping/callback', 'payping_order_id=' . $order_id, true),
					'payerName'     => $order_info['firstname'] . ' ' . $order_info['lastname'],
					'payerIdentity' => isset($order_info['email']) ? $order_info['email'] : '',
					'description'   => $this->language->get('text_order_no') . $order_info['order_id'],
					'clientRefId'   => (string)$order_id,
					'isReversible'  => true
				);

				try {
					$response = $this->sendRequest($this->baseurl . '/pay', $dataSend);

					if ($response['error']) {
						$json['error'] = sprintf($this->language->get('error_cant_connect'), $response['error']);
					} elseif ($response['http_code'] == 200) {
						$body = json_decode($response['body'], true);

						if (!empty($body['paymentCode'])) {
							$this->model_extension_payment_payping_order->addPayment($order_id, $body['paymentCode'], $amount);

							$this->logEvent($order_id, $order_info, sprintf($this->language->get('log_created'), $body['paymentCode'], number_format($amount)));

							// Prefer the gateway-provided payment URL, fall back to the standard start route
							$json['redirect'] = !empty($body['url']) ? $body['url'] : $this->baseurl . '/pay/start/' . $body['paymentCode'];
						} else {
							$json['error'] = $this->language->get('error_no_payment_code');
						}
					} else {
						$json['error'] = $this->getErrorDetails($response);
					}
				} catch (Exception $e) {
					$json['error'] = sprintf($this->language->get('error_application'), $e->getMessage());
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function callback() {
		$this->load->language('extension/payment/payping');

		if ($this->config->get('payment_payping_ioserver')) {
			$this->baseurl = 'https://api.payping.io/v3';
		}

		// The gateway returns by a POST redirect carrying status, errorCode and data
		$post_data = $this->getCallbackData();

		// Resolve the order without depending on the session: the return URL
		// carries the order id, the callback data repeats it as clientRefId
		if (!empty($this->request->get['payping_order_id'])) {
			$order_id = (int)$this->request->get['payping_order_id'];
		} elseif (!empty($post_data['clientRefId'])) {
			$order_id = (int)$post_data['clientRefId'];
		} elseif (isset($this->session->data['order_id'])) {
			$order_id = (int)$this->session->data['order_id'];
		} else {
			$this->response->redirect($this->url->link('checkout/cart', '', true));

			return;
		}

		$this->load->model('checkout/order');
		$this->load->model('extension/payment/payping_order');

		$order_info = $this->model_checkout_order->getOrder($order_id);

		if (!$order_info) {
			$this->response->redirect($this->url->link('checkout/cart', '', true));

			return;
		}

		$payment = $this->model_extension_payment_payping_order->getPayment($order_id);

		// No active PayPing payment on this order
		if (empty($payment['payment_code'])) {
			$this->response->redirect($this->url->link('checkout/cart', '', true));

			return;
		}

		// Nothing left to do for a paid order
		if ((int)$order_info['order_status_id'] != 0 && (int)$order_info['order_status_id'] == (int)$this->config->get('payment_payping_order_status_id')) {
			$this->response->redirect($this->url->link('checkout/success', '', true));

			return;
		}

		$this->document->setTitle($this->language->get('text_title'));

		$data['heading_title'] = $this->language->get('text_title');
		$data['text_results'] = $this->language->get('text_results');
		$data['results'] = '';
		$data['error_warning'] = '';

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', '', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_title'),
			'href' => $this->url->link('extension/payment/payping/callback', '', true)
		);

		$post_status = isset($this->request->post['status']) ? (int)$this->request->post['status'] : -1;

		if ($post_status === 0) {
			// Payment cancelled by the user, back to the cart so the pending order can be retried
			$this->logEvent($order_id, $order_info, $this->language->get('log_cancelled'));

			$data['error_warning'] = $this->language->get('text_user_cancelled');
			$data['button_continue'] = $this->language->get('button_view_cart');
			$data['continue'] = $this->url->link('checkout/cart', '', true);
		} else {
			$payment_code = isset($post_data['paymentCode']) ? $post_data['paymentCode'] : '';
			$transaction_id = isset($post_data['paymentRefId']) ? (string)$post_data['paymentRefId'] : '';
			$client_ref_id = isset($post_data['clientRefId']) ? (string)$post_data['clientRefId'] : '';

			// Keep the gateway reference id on the order even when the verify
			// call fails; it is what the later support check relies on
			if ($transaction_id !== '') {
				$this->model_extension_payment_payping_order->editPayment($order_id, array('refid' => $transaction_id));
			}

			if (empty($transaction_id)) {
				$error_code = isset($this->request->post['errorCode']) ? $this->request->post['errorCode'] : '';
				$this->verifyFailed($order_id, $order_info, $data, $this->checkState($error_code));
			} elseif ($client_ref_id !== '' && $client_ref_id !== (string)$order_id) {
				$this->verifyFailed($order_id, $order_info, $data, $this->language->get('error_client_ref_id'));
			} elseif (empty($payment_code) || $payment_code !== $payment['payment_code']) {
				// The callback must belong to the payment this order created
				$this->verifyFailed($order_id, $order_info, $data, $this->language->get('error_payment_code_mismatch'));
			} elseif (isset($post_data['amount']) && (int)$post_data['amount'] != (int)$payment['amount']) {
				// Amount must match what was sent to PayPing
				$this->verifyFailed($order_id, $order_info, $data, sprintf($this->language->get('error_amount_mismatch'), number_format((int)$post_data['amount']), number_format((int)$payment['amount'])));
			} elseif (!$this->model_extension_payment_payping_order->acquireLock($order_id)) {
				// Two tabs (or gateway retries) can hit the callback at the same
				// time; let the other request finish the verification
				$this->response->redirect($this->url->link('checkout/success', '', true));

				return;
			} else {
				$this->verifyPayment($order_id, $order_info, $payment, $transaction_id, $data);
			}
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/payment/payping_confirm', $data));
	}

	private function verifyPayment($order_id, $order_info, $payment, $transaction_id, &$data) {
		// Amount must match what was sent to PayPing
		$expected_amount = (int)$payment['amount'];

		$data_verify = array(
			'paymentRefId' => $transaction_id,
			'paymentCode'  => $payment['payment_code'],
			'amount'       => $expected_amount
		);

		$response = $this->sendRequest($this->baseurl . '/pay/verify', $data_verify);

		// The gateway may answer 202 or 502 while the verification is still processing; retry
		$attempts = 0;

		while (!$response['error'] && in_array($response['http_code'], array(202, 502)) && $attempts < 2) {
			$attempts++;

			sleep(3);

			$response = $this->sendRequest($this->baseurl . '/pay/verify', $data_verify);
		}

		if ($response['error']) {
			// Transport failure: nothing definitive, keep the payment code and let the buyer retry
			$this->model_extension_payment_payping_order->releaseLock($order_id);

			$this->verifyFailed($order_id, $order_info, $data, sprintf($this->language->get('error_cant_connect'), $response['error']));

			return;
		}

		if ($response['http_code'] == 409) {
			// 409 with metaData code 110 means this payment was already verified before
			$body = json_decode($response['body'], true);

			$meta = isset($body['metaData']['message']) ? $body['metaData']['message'] : array();

			if (!isset($body['metaData']['code']) || (int)$body['metaData']['code'] !== 110 || !is_array($meta)) {
				$this->model_extension_payment_payping_order->releaseLock($order_id);

				$this->verifyFailed($order_id, $order_info, $data, $this->getErrorDetails($response));

				return;
			}

			// Same binding checks apply to the duplicate-success payload
			if ((isset($meta['clientRefId']) && (string)$meta['clientRefId'] !== (string)$order_id) || (isset($meta['code']) && $meta['code'] !== $payment['payment_code']) || ((int)(isset($meta['amount']) ? $meta['amount'] : 0) != $expected_amount)) {
				$this->model_extension_payment_payping_order->releaseLock($order_id);

				$this->verifyFailed($order_id, $order_info, $data, $this->language->get('error_client_ref_id'));

				return;
			}

			$comment = sprintf(
				$this->language->get('history_duplicate'),
				isset($meta['code']) ? $meta['code'] : '',
				isset($meta['paymentRefId']) ? $meta['paymentRefId'] : '',
				isset($meta['cardNumber']) ? $meta['cardNumber'] : ''
			);

			$this->model_extension_payment_payping_order->editPayment($order_id, array(
				'refid'         => (string)(isset($meta['paymentRefId']) ? $meta['paymentRefId'] : $transaction_id),
				'card_number'   => (string)(isset($meta['cardNumber']) ? $meta['cardNumber'] : ''),
				'card_hash_pan' => (string)(isset($meta['cardHashPan']) ? $meta['cardHashPan'] : '')
			));

			$this->addPaidHistory($order_id, $order_info, $comment);

			$this->logEvent($order_id, $order_info, $this->language->get('log_duplicate'));

			$data['results'] = isset($meta['paymentRefId']) ? $meta['paymentRefId'] : $transaction_id;
			$data['button_continue'] = $this->language->get('button_complete');
			$data['continue'] = $this->url->link('checkout/success', '', true);

			return;
		}

		if ($response['http_code'] == 200) {
			$body = json_decode($response['body'], true);

			// The gateway requires binding the verified payment to this order:
			// stored payment code, verified amount and clientRefId
			if (!isset($body['code']) || $body['code'] !== $payment['payment_code']) {
				$this->model_extension_payment_payping_order->releaseLock($order_id);

				$this->verifyFailed($order_id, $order_info, $data, $this->language->get('error_payment_code_mismatch'));

				return;
			}

			$amount_verified = isset($body['amount']) ? (int)$body['amount'] : 0;

			if ($amount_verified != $expected_amount) {
				$this->model_extension_payment_payping_order->releaseLock($order_id);

				$this->verifyFailed($order_id, $order_info, $data, sprintf($this->language->get('error_amount_mismatch'), number_format($amount_verified), number_format($expected_amount)));

				return;
			}

			if (isset($body['clientRefId']) && (string)$body['clientRefId'] !== (string)$order_id) {
				$this->model_extension_payment_payping_order->releaseLock($order_id);

				$this->verifyFailed($order_id, $order_info, $data, $this->language->get('error_client_ref_id'));

				return;
			}

			$card_number = (string)(isset($body['cardNumber']) ? $body['cardNumber'] : '');
			$card_hash_pan = (string)(isset($body['cardHashPan']) ? $body['cardHashPan'] : '');

			$this->model_extension_payment_payping_order->editPayment($order_id, array(
				'refid'         => (string)(isset($body['paymentRefId']) ? $body['paymentRefId'] : $transaction_id),
				'card_number'   => $card_number,
				'card_hash_pan' => $card_hash_pan
			));

			$comment = sprintf(
				$this->language->get('history_success'),
				isset($body['code']) ? $body['code'] : '',
				isset($body['paymentRefId']) ? $body['paymentRefId'] : '',
				$card_number !== '' ? $card_number : '-'
			);

			$this->addPaidHistory($order_id, $order_info, $comment);

			$this->logEvent($order_id, $order_info, sprintf($this->language->get('log_verified'), isset($body['paymentRefId']) ? $body['paymentRefId'] : $transaction_id, $card_number !== '' ? $card_number : '-'));

			$data['results'] = isset($body['paymentRefId']) ? $body['paymentRefId'] : $transaction_id;
			$data['button_continue'] = $this->language->get('button_complete');
			$data['continue'] = $this->url->link('checkout/success', '', true);

			return;
		}

		$this->model_extension_payment_payping_order->releaseLock($order_id);

		if ($response['http_code'] == 400) {
			// A definitive gateway rejection invalidates the payment so the next attempt starts fresh
			$this->model_extension_payment_payping_order->invalidatePayment($order_id);

			$this->logEvent($order_id, $order_info, sprintf($this->language->get('log_payment_failed'), $this->getErrorDetails($response)));

			$this->verifyFailed($order_id, $order_info, $data, sprintf($this->language->get('error_transaction_failed'), $this->getErrorDetails($response)));

			return;
		}

		if (in_array($response['http_code'], array(202, 502))) {
			$this->verifyFailed($order_id, $order_info, $data, $this->language->get('error_payment_processing'));

			return;
		}

		$this->verifyFailed($order_id, $order_info, $data, sprintf($this->language->get('error_transaction_failed'), $this->checkState($response['http_code']) . ' (' . $response['http_code'] . ')'));
	}

	// Render the callback page with the failure message; the lock is already
	// released so the buyer can immediately try again
	private function verifyFailed($order_id, $order_info, &$data, $message) {
		$this->logEvent($order_id, $order_info, sprintf($this->language->get('log_verify_error'), $message));

		$data['error_warning'] = $message;
		$data['button_continue'] = $this->language->get('button_view_cart');
		$data['continue'] = $this->url->link('checkout/cart', '', true);
	}

	// PayPing expects the amount in Toman; foreign currencies are sent as-is
	private function getAmount($order_info) {
		$amount = (float)$order_info['total'];

		$currency = strtolower($order_info['currency_code']);

		if (in_array($currency, array('irht'))) {
			$amount = $amount * 1000;
		} elseif (in_array($currency, array('irhr'))) {
			$amount = $amount * 100;
		} elseif (in_array($currency, array('irr'))) {
			$amount = $amount / 10;
		} elseif (!in_array($currency, array('irt', 'toman', 'iran toman', 'iranian toman', 'iran-toman', 'iranian-toman', 'iran_toman', 'iranian_toman'))) {
			// Unknown currency: the amount cannot be converted, send it as-is
		}

		return (int)round($amount);
	}

	private function addPaidHistory($order_id, $order_info, $comment) {
		$order_status_id = (int)$this->config->get('payment_payping_order_status_id');

		// Skip the duplicate history and notification when the order is already marked as paid
		if ((int)$order_info['order_status_id'] == $order_status_id) {
			return;
		}

		$this->model_checkout_order->addOrderHistory($order_id, $order_status_id, $comment, true);
	}

	// Order note without changing the order status, visible in the admin order history
	private function logEvent($order_id, $order_info, $message) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET `order_id` = '" . (int)$order_id . "', `order_status_id` = '" . (int)$order_info['order_status_id'] . "', `comment` = '" . $this->db->escape($message) . "', `notify` = 0, `date_added` = NOW()");
	}

	// The gateway posts form-encoded data with an HTML-encoded JSON payload;
	// some posts arrive as a raw JSON body instead, accept both shapes
	private function getCallbackData() {
		if (!empty($this->request->post['data'])) {
			$post_data = json_decode(html_entity_decode($this->request->post['data'], ENT_QUOTES, 'UTF-8'), true);

			if (is_array($post_data)) {
				return $post_data;
			}
		}

		if (isset($this->request->server['REQUEST_METHOD']) && $this->request->server['REQUEST_METHOD'] == 'POST') {
			$raw_body = file_get_contents('php://input');

			if (is_string($raw_body) && trim($raw_body) !== '') {
				$post_data = json_decode($raw_body, true);

				if (is_array($post_data)) {
					return $post_data;
				}
			}
		}

		return array();
	}

	private function sendRequest($url, $data) {
		$curl = curl_init();

		curl_setopt_array($curl, array(
			CURLOPT_URL            => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_ENCODING       => '',
			CURLOPT_MAXREDIRS      => 10,
			CURLOPT_TIMEOUT        => 45,
			CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
			CURLOPT_CUSTOMREQUEST  => 'POST',
			CURLOPT_POSTFIELDS     => json_encode($data),
			CURLOPT_HTTPHEADER     => array(
				'accept: application/json',
				'authorization: Bearer ' . $this->config->get('payment_payping_api_key'),
				'cache-control: no-cache',
				'content-type: application/json',
				'X-Platform: OpenCart',
				'X-Platform-Version: 1.0.0'
			)
		));

		$raw = curl_exec($curl);
		$error = curl_error($curl);

		$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
		$http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

		curl_close($curl);

		$response_headers = array();

		if (is_string($raw) && $header_size > 0) {
			foreach (preg_split('/\r?\n/', substr($raw, 0, $header_size)) as $line) {
				if (strpos($line, ':') !== false) {
					list($name, $value) = explode(':', $line, 2);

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

		return array(
			'body'       => $body,
			'error'      => $error,
			'http_code'  => $http_code,
			'request_id' => isset($response_headers['x-paypingrequest-id']) ? $response_headers['x-paypingrequest-id'] : '',
			'trace_id'   => $trace_id
		);
	}

	// PayPing replies with RFC 7807 problem+json errors where the message for
	// the merchant sits in metaData.errors; unknown payloads fall back to the
	// raw body or a generic message. The trace id is appended for support.
	private function getErrorDetails($response) {
		$data = json_decode((string)$response['body'], true);

		$messages = array();

		if (is_array($data)) {
			foreach ((isset($data['metaData']['errors']) ? $data['metaData']['errors'] : array()) as $error) {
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

		$error_code = (int)(is_array($data) && isset($data['metaData']['code']) ? $data['metaData']['code'] : 0);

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
