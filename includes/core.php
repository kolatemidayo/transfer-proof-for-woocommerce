<?php
/**
 * Rules, storage and decisions shared by the shop and admin screens.
 *
 * Order meta: _trpf_state (waiting|rejected|confirmed), _trpf_proofs (list of proofs),
 * _trpf_hash (one row per file, used to spot a receipt that was sent before).
 *
 * @package TransferProof
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment methods that accept a proof.
 *
 * @return string[]
 */
function trpf_methods() {
	return (array) apply_filters( 'trpf_payment_methods', array( 'bacs' ) );
}

/**
 * File types customers may send.
 *
 * @return array
 */
function trpf_mimes() {
	return array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
		'pdf'      => 'application/pdf',
	);
}

/**
 * Largest file accepted, in bytes: 5 MB, or less if the server allows less.
 *
 * @return int
 */
function trpf_max_bytes() {
	return (int) min( (int) apply_filters( 'trpf_max_bytes', 5 * MB_IN_BYTES ), wp_max_upload_size() );
}

/**
 * Whether the order is paid by bank transfer.
 *
 * @param WC_Order $order Order.
 * @return bool
 */
function trpf_is_transfer( $order ) {
	return in_array( $order->get_payment_method(), trpf_methods(), true );
}

/**
 * Whether the order is still waiting for money.
 *
 * @param WC_Order $order Order.
 * @return bool
 */
function trpf_is_unpaid( $order ) {
	return $order->has_status( array( 'on-hold', 'pending' ) );
}

/**
 * Proofs sent for an order, oldest first.
 *
 * @param WC_Order $order Order.
 * @return array
 */
function trpf_proofs( $order ) {
	$p = $order->get_meta( '_trpf_proofs' );
	return is_array( $p ) ? $p : array();
}

/**
 * Latest proof, or null.
 *
 * @param WC_Order $order Order.
 * @return array|null
 */
function trpf_latest( $order ) {
	$p = trpf_proofs( $order );
	return $p ? end( $p ) : null;
}

/**
 * Where the order is: '', waiting, rejected or confirmed.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function trpf_state( $order ) {
	return (string) $order->get_meta( '_trpf_state' );
}

/**
 * Whether the customer can send a proof now.
 *
 * @param WC_Order $order Order.
 * @return bool
 */
function trpf_can_upload( $order ) {
	$max = (int) apply_filters( 'trpf_max_proofs', 5 );
	return trpf_is_transfer( $order ) && trpf_is_unpaid( $order ) && count( trpf_proofs( $order ) ) < $max;
}

/**
 * Plain-text order total, for example "₦25,000.00".
 *
 * @param WC_Order $order Order.
 * @return string
 */
function trpf_total( $order ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Private folder for proofs. The name is random and direct access is switched off where the server allows it.
 *
 * @return string Absolute path without trailing slash, or '' if it cannot be created.
 */
function trpf_dir() {
	$name = get_option( 'trpf_folder' );
	if ( ! $name ) {
		$name = 'transfer-proof-' . strtolower( wp_generate_password( 20, false ) );
		add_option( 'trpf_folder', $name, '', false );
		$name = get_option( 'trpf_folder' );
	}
	$up  = wp_upload_dir( null, false );
	$dir = $up['basedir'] . '/' . sanitize_file_name( $name );
	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return '';
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny guard files in our own folder.
		file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		file_put_contents( $dir . '/index.html', '' );
		// phpcs:enable
	}
	return $dir;
}

/**
 * Save an uploaded file against an order.
 *
 * @param WC_Order $order  Order.
 * @param array    $file   One entry from $_FILES.
 * @param string   $sender Name on the sending account.
 * @return array|WP_Error The proof, or an error whose code is a message key.
 */
function trpf_add_proof( $order, $file, $sender ) {
	if ( ! trpf_can_upload( $order ) ) {
		return new WP_Error( 'closed' );
	}
	$code = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
	if ( UPLOAD_ERR_NO_FILE === $code ) {
		return new WP_Error( 'none' );
	}
	if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code || ( isset( $file['size'] ) && $file['size'] > trpf_max_bytes() ) ) {
		return new WP_Error( 'big' );
	}
	if ( UPLOAD_ERR_OK !== $code || empty( $file['size'] ) ) {
		return new WP_Error( 'fail' );
	}
	$type = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], trpf_mimes() );
	if ( empty( $type['type'] ) || ! in_array( $type['type'], trpf_mimes(), true ) ) {
		return new WP_Error( 'type' );
	}
	if ( 'application/pdf' !== $type['type'] && ! wp_getimagesize( $file['tmp_name'] ) ) {
		return new WP_Error( 'type' );
	}
	$dir = trpf_dir();
	if ( '' === $dir ) {
		return new WP_Error( 'fail' );
	}
	$hash = hash_file( 'sha256', $file['tmp_name'] );
	foreach ( trpf_proofs( $order ) as $old ) {
		if ( $old['hash'] === $hash ) {
			return new WP_Error( 'same' );
		}
	}

	$ext   = $type['ext'];
	$point = function ( $u ) use ( $dir ) {
		$u['path']   = $dir;
		$u['url']    = '';
		$u['subdir'] = '';
		return $u;
	};
	add_filter( 'upload_dir', $point );
	if ( ! function_exists( 'wp_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$done = wp_handle_upload(
		$file,
		array(
			'test_form'                => false,
			'mimes'                    => trpf_mimes(),
			'unique_filename_callback' => function () use ( $ext ) {
				return strtolower( wp_generate_password( 32, false ) ) . '.' . $ext;
			},
		)
	);
	remove_filter( 'upload_dir', $point );
	if ( empty( $done['file'] ) ) {
		return new WP_Error( 'fail' );
	}

	$proof    = array(
		'id'     => strtolower( wp_generate_password( 12, false ) ),
		'file'   => basename( $done['file'] ),
		'mime'   => $type['type'],
		'hash'   => $hash,
		'time'   => time(),
		'sender' => $sender,
		'reason' => '',
	);
	$proofs   = trpf_proofs( $order );
	$proofs[] = $proof;
	$order->update_meta_data( '_trpf_proofs', $proofs );
	$order->update_meta_data( '_trpf_state', 'waiting' );
	$order->add_meta_data( '_trpf_hash', $hash );
	$order->save();
	$order->add_order_note( __( 'Customer sent proof of transfer. Check your bank account, then confirm it.', 'transfer-proof-for-woocommerce' ) );
	delete_transient( 'trpf_waiting' );
	do_action( 'trpf_proof_added', $order, $proof );
	return $proof;
}

/**
 * Other orders that were sent exactly the same file.
 *
 * @param WC_Order $order Order.
 * @param array    $proof Proof.
 * @return WC_Order[]
 */
function trpf_reused_on( $order, $proof ) {
	$found = wc_get_orders(
		array(
			'limit'      => 4,
			'meta_key'   => '_trpf_hash', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => $proof['hash'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return array_values(
		array_filter(
			$found,
			function ( $o ) use ( $order ) {
				return $o->get_id() !== $order->get_id();
			}
		)
	);
}

/**
 * The money has arrived: mark the order as paid.
 *
 * @param WC_Order $order Order.
 * @return bool False if somebody already dealt with it.
 */
function trpf_confirm( $order ) {
	if ( 'waiting' !== trpf_state( $order ) || ! trpf_is_unpaid( $order ) ) {
		return false;
	}
	$order->update_meta_data( '_trpf_state', 'confirmed' );
	$order->save();
	/* translators: %s: staff member's name. */
	$order->add_order_note( sprintf( __( 'Bank transfer confirmed by %s.', 'transfer-proof-for-woocommerce' ), wp_get_current_user()->display_name ) );
	$order->payment_complete();
	delete_transient( 'trpf_waiting' );
	do_action( 'trpf_confirmed', $order );
	return true;
}

/**
 * Ask the customer for another proof.
 *
 * @param WC_Order $order  Order.
 * @param string   $reason Message the customer will read.
 * @return bool False if somebody already dealt with it.
 */
function trpf_reject( $order, $reason ) {
	$proofs = trpf_proofs( $order );
	if ( ! $proofs || 'waiting' !== trpf_state( $order ) || ! trpf_is_unpaid( $order ) ) {
		return false;
	}
	$proofs[ count( $proofs ) - 1 ]['reason'] = $reason;
	$order->update_meta_data( '_trpf_proofs', $proofs );
	$order->update_meta_data( '_trpf_state', 'rejected' );
	$order->save();
	/* translators: 1: staff member's name, 2: reason. */
	$order->add_order_note( sprintf( __( '%1$s asked the customer for another proof: %2$s', 'transfer-proof-for-woocommerce' ), wp_get_current_user()->display_name, $reason ) );
	delete_transient( 'trpf_waiting' );
	do_action( 'trpf_rejected', $order, $reason );
	return true;
}

/**
 * Orders with a proof to check, oldest first.
 *
 * @param int $limit How many.
 * @return WC_Order[]
 */
function trpf_waiting_orders( $limit = 50 ) {
	return wc_get_orders(
		array(
			'limit'      => $limit,
			'status'     => array( 'on-hold', 'pending' ),
			'meta_key'   => '_trpf_state', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => 'waiting', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'orderby'    => 'date',
			'order'      => 'ASC',
		)
	);
}

// Someone changed the order status by hand: keep our own state in step.
add_action(
	'woocommerce_order_status_changed',
	function ( $id, $from, $to, $order ) {
		if ( 'waiting' === trpf_state( $order ) && ! in_array( $to, array( 'on-hold', 'pending' ), true ) ) {
			$order->update_meta_data( '_trpf_state', in_array( $to, wc_get_is_paid_statuses(), true ) ? 'confirmed' : '' );
			$order->save_meta_data();
		}
		delete_transient( 'trpf_waiting' );
	},
	10,
	4
);

/**
 * Delete the files that belong to an order.
 *
 * @param WC_Order $order Order.
 */
function trpf_delete_files( $order ) {
	$dir = trpf_dir();
	foreach ( trpf_proofs( $order ) as $p ) {
		$f = $dir . '/' . basename( $p['file'] );
		if ( '' !== $dir && is_file( $f ) ) {
			wp_delete_file( $f );
		}
	}
	delete_transient( 'trpf_waiting' );
}

add_action(
	'woocommerce_before_delete_order',
	function ( $id, $order ) {
		if ( $order instanceof WC_Order ) {
			trpf_delete_files( $order );
		}
	},
	10,
	2
);
add_action(
	'before_delete_post',
	function ( $id ) {
		if ( 'shop_order' === get_post_type( $id ) ) {
			$order = wc_get_order( $id );
			if ( $order instanceof WC_Order ) {
				trpf_delete_files( $order );
			}
		}
	}
);
