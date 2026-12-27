<?php
/**
 * Personal data: suggested policy text, export and erase.
 *
 * @package TransferProof
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_init',
	function () {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Transfer Proof for WooCommerce', wp_kses_post( '<p>' . __( 'If you pay by bank transfer, you can upload a receipt. We keep the file, the account name you type and the time you sent it with your order, and only our staff can open it.', 'transfer-proof-for-woocommerce' ) . '</p>' ) );
		}
	}
);

/**
 * Orders by email address, one page at a time.
 *
 * @param string $email Email.
 * @param int    $page  Page.
 * @return WC_Order[]
 */
function trpf_orders_by_email( $email, $page ) {
	return wc_get_orders(
		array(
			'billing_email' => $email,
			'limit'         => 20,
			'paged'         => $page,
			'orderby'       => 'ID',
			'order'         => 'ASC',
			'type'          => 'shop_order',
		)
	);
}

add_filter(
	'wp_privacy_personal_data_exporters',
	function ( $list ) {
		$list['transfer-proof'] = array(
			'exporter_friendly_name' => __( 'Proofs of bank transfer', 'transfer-proof-for-woocommerce' ),
			'callback'               => function ( $email, $page = 1 ) {
				$orders = trpf_orders_by_email( $email, $page );
				$data   = array();
				foreach ( $orders as $o ) {
					foreach ( trpf_proofs( $o ) as $p ) {
						$data[] = array(
							'group_id'    => 'trpf',
							'group_label' => __( 'Proofs of bank transfer', 'transfer-proof-for-woocommerce' ),
							'item_id'     => 'trpf-' . $p['id'],
							'data'        => array(
								array( 'name' => __( 'Order', 'transfer-proof-for-woocommerce' ), 'value' => $o->get_order_number() ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
								array( 'name' => __( 'Sent on', 'transfer-proof-for-woocommerce' ), 'value' => wp_date( 'Y-m-d H:i', $p['time'] ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
								array( 'name' => __( 'Account name', 'transfer-proof-for-woocommerce' ), 'value' => $p['sender'] ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
							),
						);
					}
				}
				return array(
					'data' => $data,
					'done' => count( $orders ) < 20,
				);
			},
		);
		return $list;
	}
);

add_filter(
	'wp_privacy_personal_data_erasers',
	function ( $list ) {
		$list['transfer-proof'] = array(
			'eraser_friendly_name' => __( 'Proofs of bank transfer', 'transfer-proof-for-woocommerce' ),
			'callback'             => function ( $email, $page = 1 ) {
				$orders  = trpf_orders_by_email( $email, $page );
				$removed = false;
				$kept    = false;
				foreach ( $orders as $o ) {
					if ( ! trpf_proofs( $o ) ) {
						continue;
					}
					if ( trpf_is_unpaid( $o ) ) {
						$kept = true; // Still needed to confirm the payment.
						continue;
					}
					trpf_delete_files( $o );
					$o->delete_meta_data( '_trpf_proofs' );
					$o->delete_meta_data( '_trpf_hash' );
					$o->save();
					$removed = true;
				}
				return array(
					'items_removed'  => $removed,
					'items_retained' => $kept,
					'messages'       => $kept ? array( __( 'Proofs for unpaid orders were kept until the payment is settled.', 'transfer-proof-for-woocommerce' ) ) : array(),
					'done'           => count( $orders ) < 20,
				);
			},
		);
		return $list;
	}
);
