<?php
/**
 * What the customer sees: the "Send proof of payment" box and its upload.
 *
 * @package TransferProof
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link to the order page, where the box is.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function trpf_order_link( $order ) {
	return $order->get_checkout_order_received_url() . '#transfer-proof';
}

/**
 * Signature that proves this browser has already seen the order page.
 *
 * @param WC_Order $order Order.
 * @param int      $end   When it stops working.
 * @return string
 */
function trpf_seen_sign( $order, $end ) {
	return wp_hash( 'trpf_seen|' . $order->get_id() . '|' . $order->get_order_key() . '|' . $end, 'nonce' );
}

/**
 * Remember, for one hour, that this browser was allowed to see the order. Call it only after
 * checking a nonce that is printed on the order page itself.
 *
 * WooCommerce asks guests to confirm their email on every load of an older order, so without
 * this they would never see the result of sending a file.
 *
 * @param WC_Order $order Order.
 */
function trpf_remember( $order ) {
	$end = time() + HOUR_IN_SECONDS;
	wc_setcookie( 'trpf_seen_' . $order->get_id(), $end . '-' . trpf_seen_sign( $order, $end ), $end, is_ssl(), true );
}
add_filter(
	'woocommerce_order_email_verification_required',
	function ( $ask, $order ) {
		$name = $order instanceof WC_Order ? 'trpf_seen_' . $order->get_id() : '';
		if ( ! $ask || '' === $name || empty( $_COOKIE[ $name ] ) ) {
			return $ask;
		}
		$part = explode( '-', sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ), 2 );
		return ! ( 2 === count( $part ) && (int) $part[0] > time() && hash_equals( trpf_seen_sign( $order, (int) $part[0] ), $part[1] ) );
	},
	10,
	2
);

/**
 * Messages shown after an upload.
 *
 * @param string $code Result code.
 * @return string
 */
function trpf_message( $code ) {
	$all = array(
		'none'   => __( 'Choose a picture or PDF of your receipt first.', 'transfer-proof-for-woocommerce' ),
		/* translators: %s: size such as 5 MB. */
		'big'    => sprintf( __( 'That file is too large. Send one smaller than %s, or a screenshot.', 'transfer-proof-for-woocommerce' ), size_format( trpf_max_bytes() ) ),
		'type'   => __( 'We can’t open that file. Send a photo, a screenshot or a PDF.', 'transfer-proof-for-woocommerce' ),
		'same'   => __( 'You already sent this file. Please choose a different one.', 'transfer-proof-for-woocommerce' ),
		'closed' => __( 'This order isn’t waiting for proof of payment. Contact us if something looks wrong.', 'transfer-proof-for-woocommerce' ),
		'old'    => __( 'This page was open for a long time. Please choose your file and send it again.', 'transfer-proof-for-woocommerce' ),
		'fail'   => __( 'Your file didn’t reach us. Check your connection and try again.', 'transfer-proof-for-woocommerce' ),
	);
	return isset( $all[ $code ] ) ? $all[ $code ] : '';
}

/**
 * Print the box for one order.
 *
 * @param WC_Order $order Order.
 */
function trpf_panel( $order ) {
	static $done = array();
	$id = $order->get_id();
	if ( isset( $done[ $id ] ) || ! trpf_is_transfer( $order ) ) {
		return;
	}
	$state = trpf_state( $order );
	if ( ! trpf_is_unpaid( $order ) && 'confirmed' !== $state ) {
		return;
	}
	$done[ $id ] = true;

	wp_enqueue_style( 'trpf', TRPF_URL . 'assets/proof.css', array(), TRPF_VERSION );
	wp_enqueue_script( 'trpf', TRPF_URL . 'assets/proof.js', array(), TRPF_VERSION, true );
	wp_localize_script(
		'trpf',
		'trpfText',
		array(
			'max'     => trpf_max_bytes(),
			'big'     => trpf_message( 'big' ),
			'none'    => trpf_message( 'none' ),
			'sending' => __( 'Sending…', 'transfer-proof-for-woocommerce' ),
			'copied'  => __( 'Copied', 'transfer-proof-for-woocommerce' ),
		)
	);

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
	$code   = isset( $_GET['trpf'] ) ? sanitize_key( wp_unslash( $_GET['trpf'] ) ) : '';
	$error  = trpf_message( $code );
	$latest = trpf_latest( $order );
	/* translators: %s: order number. Customers type this as the bank transfer narration, so keep it short. */
	$ref = sprintf( __( 'Order %s', 'transfer-proof-for-woocommerce' ), $order->get_order_number() );

	echo '<section class="trpf" id="transfer-proof" aria-labelledby="trpf-h">';
	if ( 'confirmed' === $state ) {
		echo '<h2 id="trpf-h">' . esc_html__( 'We’ve received your transfer', 'transfer-proof-for-woocommerce' ) . '</h2><p>' . esc_html__( 'Thank you. Your payment is confirmed.', 'transfer-proof-for-woocommerce' ) . '</p></section>';
		return;
	}
	if ( 'waiting' === $state ) {
		echo '<h2 id="trpf-h">' . esc_html__( 'We’re checking your transfer', 'transfer-proof-for-woocommerce' ) . '</h2>';
		echo '<p role="status">' . esc_html__( 'Your proof of payment has arrived. We’ll email you as soon as we confirm the money.', 'transfer-proof-for-woocommerce' ) . '</p>';
	} else {
		echo '<h2 id="trpf-h">' . esc_html__( 'Send your proof of payment', 'transfer-proof-for-woocommerce' ) . '</h2>';
		if ( 'rejected' === $state && $latest ) {
			echo '<p class="trpf-bad"><strong>' . esc_html__( 'Please send another proof.', 'transfer-proof-for-woocommerce' ) . '</strong> ' . esc_html( $latest['reason'] ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'After your transfer, send us the receipt here so we can confirm your order faster.', 'transfer-proof-for-woocommerce' ) . '</p>';
		}
		$copy = '<button type="button" class="trpf-copy" data-copy="%s">' . esc_html__( 'Copy', 'transfer-proof-for-woocommerce' ) . '</button>';
		echo '<dl class="trpf-pay"><div><dt>' . esc_html__( 'Amount to transfer', 'transfer-proof-for-woocommerce' ) . '</dt><dd>' . esc_html( trpf_total( $order ) ) . ' ' . sprintf( $copy, esc_attr( $order->get_total() ) ) . '</dd></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		echo '<div><dt>' . esc_html__( 'Use this as the narration or reference', 'transfer-proof-for-woocommerce' ) . '</dt><dd>' . esc_html( $ref ) . ' ' . sprintf( $copy, esc_attr( $ref ) ) . '</dd></div></dl>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
	}
	if ( $error ) {
		echo '<p class="trpf-bad" role="alert">' . esc_html( $error ) . '</p>';
	}
	if ( trpf_can_upload( $order ) ) {
		$again = 'waiting' === $state;
		if ( $again ) {
			echo '<details' . ( $error ? ' open' : '' ) . '><summary>' . esc_html__( 'Sent the wrong file? Send another', 'transfer-proof-for-woocommerce' ) . '</summary>';
		}
		$action = add_query_arg(
			array(
				'action' => 'trpf_upload',
				'order'  => $id,
				'key'    => $order->get_order_key(),
			),
			admin_url( 'admin-post.php' )
		);
		echo '<form class="trpf-form" method="post" enctype="multipart/form-data" action="' . esc_url( $action ) . '">';
		wp_nonce_field( 'trpf_upload_' . $id, 'trpf_nonce', false );
		echo '<input type="hidden" name="back" value="' . ( is_wc_endpoint_url( 'view-order' ) ? 'account' : 'order' ) . '">';
		echo '<p><label for="trpf-file">' . esc_html__( 'Photo, screenshot or PDF of your receipt', 'transfer-proof-for-woocommerce' ) . '</label><input type="file" id="trpf-file" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf" required></p>';
		echo '<p><label for="trpf-sender">' . esc_html__( 'Name on the account you paid from (optional)', 'transfer-proof-for-woocommerce' ) . '</label><input type="text" id="trpf-sender" name="sender" maxlength="80" autocomplete="off"></p>';
		echo '<p class="trpf-bad trpf-js" role="alert" hidden></p>';
		echo '<button type="submit" class="button alt wp-element-button">' . esc_html__( 'Send proof of payment', 'transfer-proof-for-woocommerce' ) . '</button></form>';
		if ( $again ) {
			echo '</details>';
		}
	} elseif ( 'waiting' !== $state ) {
		echo '<p>' . esc_html__( 'You’ve reached the limit for this order. Please contact us so we can help.', 'transfer-proof-for-woocommerce' ) . '</p>';
	}
	echo '</section>';
}

add_action(
	'init',
	function () {
		foreach ( trpf_methods() as $m ) {
			add_action(
				'woocommerce_thankyou_' . $m,
				function ( $id ) {
					$order = wc_get_order( $id );
					if ( $order ) {
						trpf_panel( $order );
					}
				},
				20
			);
		}
	}
);
add_action(
	'woocommerce_view_order',
	function ( $id ) {
		$order = wc_get_order( $id );
		if ( ! $order ) {
			return;
		}
		// WooCommerce shows the account details after checkout only, so repeat them here while payment is due.
		if ( 'bacs' === $order->get_payment_method() && trpf_is_unpaid( $order ) && 'waiting' !== trpf_state( $order ) ) {
			$gateways = WC()->payment_gateways()->payment_gateways();
			if ( isset( $gateways['bacs'] ) && is_callable( array( $gateways['bacs'], 'thankyou_page' ) ) ) {
				$gateways['bacs']->thankyou_page( $id );
			}
		}
		trpf_panel( $order );
	},
	5
);

// Offer the box from My account → Orders too.
add_filter(
	'woocommerce_my_account_my_orders_actions',
	function ( $actions, $order ) {
		if ( trpf_can_upload( $order ) && 'waiting' !== trpf_state( $order ) ) {
			$actions['trpf'] = array(
				'url'  => $order->get_view_order_url() . '#transfer-proof',
				'name' => __( 'Send proof', 'transfer-proof-for-woocommerce' ),
			);
		}
		return $actions;
	},
	10,
	2
);

/**
 * Receive an upload, then return to the order page.
 */
function trpf_handle_upload() {
	// phpcs:disable WordPress.Security.NonceVerification -- the order key is checked first, the nonce right after.
	$id    = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
	$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
	$order = $id ? wc_get_order( $id ) : false;
	if ( ! $order instanceof WC_Order || '' === $key || ! hash_equals( $order->get_order_key(), $key ) ) {
		wp_die( esc_html__( 'We couldn’t find that order. Open the link in your order email and try again.', 'transfer-proof-for-woocommerce' ), '', array( 'response' => 404 ) );
	}
	$nonce = isset( $_POST['trpf_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['trpf_nonce'] ) ) : '';
	if ( '' === $nonce && empty( $_FILES ) ) {
		$result = new WP_Error( 'big' ); // The server throws the whole form away when the file is over its limit.
	} elseif ( ! wp_verify_nonce( $nonce, 'trpf_upload_' . $id ) ) {
		$result = new WP_Error( 'old' );
	} else {
		trpf_remember( $order );
		$sender = isset( $_POST['sender'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['sender'] ) ), 0, 80 ) : '';
		$file   = isset( $_FILES['proof'] ) && ! is_array( $_FILES['proof']['name'] ) ? $_FILES['proof'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked in trpf_add_proof().
		$result = trpf_add_proof( $order, $file, $sender );
	}
	$account = isset( $_POST['back'] ) && 'account' === $_POST['back'] && is_user_logged_in();
	// phpcs:enable
	$url = $account ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
	$url = add_query_arg( 'trpf', is_wp_error( $result ) ? $result->get_error_code() : 'sent', $url );
	wp_safe_redirect( $url . '#transfer-proof' );
	exit;
}
add_action( 'admin_post_trpf_upload', 'trpf_handle_upload' );
add_action( 'admin_post_nopriv_trpf_upload', 'trpf_handle_upload' );

// Put the link in the "order received, waiting for payment" email.
add_action(
	'woocommerce_email_before_order_table',
	function ( $order, $to_admin, $plain, $email = null ) {
		if ( $to_admin || ! $order instanceof WC_Order || ! $email || 'customer_on_hold_order' !== $email->id || ! trpf_can_upload( $order ) ) {
			return;
		}
		$text = __( 'Paid already? Send your proof of payment', 'transfer-proof-for-woocommerce' );
		if ( $plain ) {
			echo "\n" . esc_html( $text ) . ': ' . esc_url_raw( trpf_order_link( $order ) ) . "\n\n";
		} else {
			echo '<p><a href="' . esc_url( trpf_order_link( $order ) ) . '"><strong>' . esc_html( $text ) . '</strong></a></p>';
		}
	},
	20,
	4
);
