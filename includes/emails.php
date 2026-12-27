<?php
/**
 * Two emails, both listed in WooCommerce → Settings → Emails.
 *
 * @package TransferProof
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'woocommerce_email_classes',
	function ( $list ) {
		require_once TRPF_DIR . 'includes/class-trpf-email.php';
		$list['TRPF_Email_New']   = new TRPF_Email_New();
		$list['TRPF_Email_Again'] = new TRPF_Email_Again();
		return $list;
	}
);

/**
 * Send one of our emails.
 *
 * @param string   $which  Class name.
 * @param WC_Order $order  Order.
 * @param string   $detail Sender name or reason.
 * @return bool Whether it was handed to the mail system.
 */
function trpf_send( $which, $order, $detail ) {
	$all = WC()->mailer()->get_emails();
	if ( isset( $all[ $which ] ) ) {
		return (bool) $all[ $which ]->trigger( $order, $detail );
	}
	return false;
}
add_action(
	'trpf_proof_added',
	function ( $order, $proof ) {
		trpf_send( 'TRPF_Email_New', $order, $proof['sender'] );
	},
	10,
	2
);
add_action(
	'trpf_rejected',
	function ( $order, $reason ) {
		trpf_send( 'TRPF_Email_Again', $order, $reason );
	},
	10,
	2
);
