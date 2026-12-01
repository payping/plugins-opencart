<?php
// Heading
$_['heading_title']              = '<b style="color:#172b4d;">PayPing Gateway for OpenCart</b>';

// Text
$_['text_payping']             = '<a href="https://payping.io/" target="_blank" rel="noopener"><img src="../extension/payping/admin/view/image/payment/payping.png" alt="PayPing" title="PayPing" style="border: 1px solid #EEEEEE;" /><br/><span style="font-size:11px;">Offered free of charge by PayPing</span></a>';
$_['text_extension']             = 'Extensions';
$_['text_success']               = 'Success: The PayPing gateway settings have been modified!';
$_['text_edit']                  = 'Edit PayPing Gateway Settings';
$_['text_support']               = 'Support';
$_['text_support_title']         = 'PayPing PHP Team';

// Entry
$_['entry_api_key']              = 'PayPing TOKEN';
$_['entry_title']                = 'Gateway Title';
$_['entry_ioserver']             = 'Connect to international server';
$_['entry_order_status']         = 'Order Status after successful payment';
$_['entry_status']               = 'PayPing Gateway Status';
$_['entry_sort_order']           = 'Sort Order';

// Help
$_['help_title']                 = 'The title shown to customers at checkout. Leave empty for the default title.';
$_['help_ioserver']              = 'When enabled, requests are sent to the PayPing international server.';
$_['help_refund_enabled']        = 'When enabled, the PayPing panel on the order page gets a refund button. The token needs refund access and the refund wallet must be charged in the PayPing panel.';

// Order panel
$_['text_panel_title']           = 'PayPing gateway (order #%s)';
$_['text_panel_paycode']         = 'Payment code';
$_['text_panel_amount']          = 'Paid amount';
$_['text_panel_refid']           = 'PayPing ref';
$_['text_panel_card']            = 'Card number';
$_['text_panel_refunded']        = 'Refunded amount';
$_['text_panel_refund_state']    = 'Refund state';
$_['text_toman']                 = 'Toman';
$_['button_reverify']            = 'Re-verify';
$_['button_refund']              = 'Refund';
$_['button_refund_status']       = 'Refresh refund status';
$_['button_refund_quote']        = 'Wage quote';
$_['text_refund_placeholder']    = 'Refund amount (max %s)';
$_['text_refund_hint']           = 'The refund amount is in Toman and capped at the remaining refundable rest (%s Toman). The amount is always sent explicitly and never refunds the whole payment unchecked.';
$_['error_no_payment_row']       = 'No active PayPing payment is stored for this order.';
$_['error_order_not_found']      = 'Order not found!';
$_['text_already_paid']          = 'This order has already been paid.';
$_['error_refunded_payment']     = 'This order was paid and refunded; use the "Refresh refund status" button to follow the refund.';
$_['error_reverify_data']        = 'The stored payment code or gateway ref is missing for the re-verification.';
$_['error_verify_in_progress']   = 'Another check for this order is in progress; please try again shortly.';
$_['text_reverify_ok']           = 'The payment was verified and the order is completed.';
$_['text_reverify_duplicate_ok'] = 'This payment had already been verified; the order is completed.';
$_['history_admin_verified']     = "The payment of this order was verified by the admin re-check.\nTransaction ref: %s";
$_['log_duplicate']              = 'This payment had already been verified; the order is now completed.';
$_['log_verified']               = 'Payment verified; ref: %s, card: %s';
$_['log_verify_error']           = 'Payment verification failed: %s';

// Gateway errors (shared with the catalog side)
$_['error_cant_connect']         = 'Connection to the PayPing gateway failed! Error: %s';
$_['error_payment_code_mismatch'] = 'The returned payment code does not match the stored payment code.';
$_['error_amount_mismatch']      = 'The verified amount (%s Toman) does not match the order amount (%s Toman).';
$_['error_transaction_failed']   = 'Transaction failed - error: %s';
$_['error_unknown']              = 'Unspecified error from the PayPing gateway (code %s)';
$_['error_payment_processing']   = 'The verification is still processing; please try again shortly.';
$_['text_error_code']            = ' | Error code: %s';
$_['text_trace_id']              = ' | PayPing trace id: %s';
$_['text_request_id']            = ' | Request id: %s';
$_['error_status_undefined']     = 'Unspecified error';

// Refund
$_['error_refund_disabled']      = 'The PayPing refund service is disabled; enable it in the gateway settings.';
$_['error_refund_fully']         = 'This order has been fully refunded and nothing refundable is left.';
$_['error_refund_amount']        = 'The refund amount must be greater than zero.';
$_['error_refund_over']          = 'The refund amount (%s Toman) exceeds the refundable rest of this order.';
$_['error_refund_unauthorized']  = 'The gateway token is invalid or expired; replace it in the PayPing panel and update the gateway settings.';
$_['error_refund_forbidden']     = 'This token has no refund access or the refund service is not activated for the account; create a token with refund access and contact PayPing support if it repeats.';
$_['error_refund_initialize']    = 'The refund service initialization failed';
$_['text_refund_full']           = 'full';
$_['text_refund_partial']        = 'partial';
$_['text_pending_recharge']      = 'awaiting refund wallet recharge';
$_['log_refund_created']         = '%s refund registered for %s Toman';
$_['text_refund_created']        = 'A refund of %s Toman has been registered.';
$_['log_refund_state']           = 'Refund state: %s | amount: %s Toman';
$_['text_refund_state']          = 'Refund state: %s | amount: %s Toman';
$_['text_bank_tracking']         = ' | bank tracking code: %s';
$_['text_refund_service_ok']     = 'The PayPing refund service is active.';
$_['entry_refund_enabled']       = 'Enable refund service';
$_['entry_purge']                = 'Delete payment data';
$_['button_purge']               = 'Purge PayPing data';
$_['help_purge']                 = 'Permanently deletes all stored payment data (payment codes, references, card numbers and refund history). Uninstalling the extension keeps the data; this button is the only real deletion.';
$_['text_purge_done']            = 'The payment data has been deleted.';
$_['js_purge_confirm']           = 'Warning: all PayPing payment data (payment codes, references, card numbers and refund history) will be permanently deleted and cannot be restored. Are you sure?';
$_['text_refund_service']        = 'Refund service status';
$_['button_refund_check']        = 'Check refund service';
$_['text_refund_balance']        = 'Wallet balance';
$_['text_refund_tariff']         = 'Wage tariff';

// Refund dialog (JavaScript)
$_['js_refund_over']             = 'The entered amount exceeds the refundable rest.';
$_['js_refund_fully']            = 'This order has already been fully refunded.';
$_['js_refund_invalid']          = 'The refund amount is not valid; enter a number greater than zero.';
$_['js_refund_quote_prefix']     = 'Refund amount:';
$_['js_refund_quote_wage']       = 'Wallet wage:';
$_['js_refund_quote_full']       = 'This refund returns the complete remaining payment.';
$_['js_refund_quote_confirm']    = 'Proceed with the refund?';

// Error
$_['error_permission']           = 'Warning: You do not have permission to modify the PayPing gateway settings!';
$_['error_api_key']              = 'TOKEN is required!';
