<?php
/**
 * Staff side: the Bank transfers screen, the order box and the order list column.
 *
 * @package TransferProof
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TRPF_CAP = 'edit_shop_orders';

/**
 * Number of transfers to check.
 *
 * @return int
 */
function trpf_waiting_count() {
	$n = get_transient( 'trpf_waiting' );
	if ( false === $n ) {
		$n = count( trpf_waiting_orders( 100 ) );
		set_transient( 'trpf_waiting', $n, 10 * MINUTE_IN_SECONDS );
	}
	return (int) $n;
}

add_action(
	'admin_menu',
	function () {
		$n     = current_user_can( TRPF_CAP ) ? trpf_waiting_count() : 0;
		$badge = $n ? ' <span class="awaiting-mod"><span class="pending-count">' . ( $n > 99 ? '99+' : number_format_i18n( $n ) ) . '</span></span>' : '';
		add_submenu_page( 'woocommerce', __( 'Bank transfers', 'transfer-proof-for-woocommerce' ), __( 'Bank transfers', 'transfer-proof-for-woocommerce' ) . $badge, TRPF_CAP, 'transfer-proof', 'trpf_screen', 2 );
	},
	60
);

add_filter(
	'plugin_action_links_' . plugin_basename( TRPF_FILE ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=transfer-proof' ) ) . '">' . esc_html__( 'Check transfers', 'transfer-proof-for-woocommerce' ) . '</a>' );
		return $links;
	}
);

add_action(
	'admin_enqueue_scripts',
	function () {
		$s = get_current_screen();
		if ( $s && ( false !== strpos( $s->id, 'transfer-proof' ) || in_array( $s->id, array( 'shop_order', 'edit-shop_order', wc_get_page_screen_id( 'shop-order' ) ), true ) ) ) {
			wp_enqueue_style( 'trpf-admin', TRPF_URL . 'assets/admin.css', array(), TRPF_VERSION );
		}
	}
);

/**
 * Private link to a proof file.
 *
 * @param WC_Order $order Order.
 * @param array    $proof Proof.
 * @return string
 */
function trpf_file_link( $order, $proof ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=trpf_view&order=' . $order->get_id() . '&proof=' . $proof['id'] ), 'trpf_view_' . $proof['id'] );
}

// Show a file, to staff only.
add_action(
	'admin_post_trpf_view',
	function () {
		$id = isset( $_GET['proof'] ) ? sanitize_key( wp_unslash( $_GET['proof'] ) ) : '';
		check_admin_referer( 'trpf_view_' . $id );
		$order = current_user_can( TRPF_CAP ) && isset( $_GET['order'] ) ? wc_get_order( absint( $_GET['order'] ) ) : false;
		foreach ( $order instanceof WC_Order ? trpf_proofs( $order ) : array() as $p ) {
			$file = trpf_dir() . '/' . basename( $p['file'] );
			if ( $p['id'] === $id && is_file( $file ) && in_array( $p['mime'], trpf_mimes(), true ) ) {
				while ( ob_get_level() ) {
					ob_end_clean();
				}
				nocache_headers();
				header( 'Content-Type: ' . $p['mime'] );
				header( 'Content-Length: ' . filesize( $file ) );
				header( 'Content-Disposition: inline; filename="proof-' . $order->get_id() . '.' . pathinfo( $file, PATHINFO_EXTENSION ) . '"' );
				header( 'X-Content-Type-Options: nosniff' );
				readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
				exit;
			}
		}
		wp_die( esc_html__( 'That file isn’t available. It may have been deleted, or you may not have permission to see it.', 'transfer-proof-for-woocommerce' ), '', array( 'response' => 404 ) );
	}
);

/**
 * Ready-made reasons for asking again. Customers read these.
 *
 * @return array
 */
function trpf_reasons() {
	return array(
		'missing' => __( 'We haven’t seen the money in our account yet. Please check that the transfer went through.', 'transfer-proof-for-woocommerce' ),
		'amount'  => __( 'The amount doesn’t match your order total. Please send the balance, then the new receipt.', 'transfer-proof-for-woocommerce' ),
		'unclear' => __( 'We can’t read the receipt. Please send a clearer picture.', 'transfer-proof-for-woocommerce' ),
		'wrong'   => __( 'This receipt is for a different payment. Please send the one for this order.', 'transfer-proof-for-woocommerce' ),
	);
}

/**
 * One transfer to check, with its two buttons.
 *
 * @param WC_Order $order Order.
 * @param string   $back  "list" or "order".
 */
function trpf_card( $order, $back ) {
	$p = trpf_latest( $order );
	if ( ! $p ) {
		return;
	}
	$id   = $order->get_id();
	$link = trpf_file_link( $order, $p );
	echo '<div class="trpf-card"><a class="trpf-pic" href="' . esc_url( $link ) . '" target="_blank" rel="noopener">';
	if ( 'application/pdf' === $p['mime'] ) {
		echo '<span class="trpf-pdf">' . esc_html__( 'Open PDF receipt', 'transfer-proof-for-woocommerce' ) . '</span>';
	} else {
		/* translators: %s: order number. */
		echo '<img loading="lazy" src="' . esc_url( $link ) . '" alt="' . esc_attr( sprintf( __( 'Receipt for order #%s. Opens full size.', 'transfer-proof-for-woocommerce' ), $order->get_order_number() ) ) . '">';
	}
	echo '</a><div class="trpf-info"><p class="trpf-sum">' . esc_html( trpf_total( $order ) ) . '</p>';
	echo '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html( '#' . $order->get_order_number() . ' ' . $order->get_formatted_billing_full_name() ) . '</a><br>';
	if ( '' !== $p['sender'] ) {
		/* translators: %s: account name. */
		echo esc_html( sprintf( __( 'Paid from: %s', 'transfer-proof-for-woocommerce' ), $p['sender'] ) ) . '<br>';
	}
	/* translators: %s: time, for example "2 hours". */
	echo '<span class="description">' . esc_html( sprintf( __( 'Sent %s ago', 'transfer-proof-for-woocommerce' ), human_time_diff( $p['time'] ) ) ) . '</span></p>';

	$same = trpf_reused_on( $order, $p );
	if ( $same ) {
		$links = array();
		foreach ( $same as $o ) {
			$links[] = '<a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a>';
		}
		/* translators: %s: list of order links. */
		echo '<p class="trpf-warn"><strong>' . esc_html__( 'Be careful.', 'transfer-proof-for-woocommerce' ) . '</strong> ' . wp_kses_post( sprintf( __( 'This same file was also sent for order %s.', 'transfer-proof-for-woocommerce' ), implode( ', ', $links ) ) ) . '</p>';
	}

	if ( 'waiting' === trpf_state( $order ) && trpf_is_unpaid( $order ) ) {
		$base = wp_nonce_url( admin_url( 'admin-post.php?action=trpf_decide&order=' . $id . '&back=' . $back . '&proof=' . $p['id'] ), 'trpf_decide_' . $id );
		if ( 'order' === $back ) {
			// Inside the order form, so plain links: a form can't sit in another form.
			echo '<p class="trpf-tip">' . esc_html__( 'Check your bank account first. A receipt picture can be edited.', 'transfer-proof-for-woocommerce' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'do', 'confirm', $base ) ) . '">' . esc_html__( 'Money received', 'transfer-proof-for-woocommerce' ) . '</a></p>';
			echo '<details><summary>' . esc_html__( 'Ask for another proof', 'transfer-proof-for-woocommerce' ) . '</summary><ul>';
			foreach ( trpf_reasons() as $k => $r ) {
				echo '<li><a href="' . esc_url( add_query_arg( array( 'do' => 'reject', 'reason' => $k ), $base ) ) . '">' . esc_html( $r ) . '</a></li>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}
			echo '</ul></details>';
		} else {
			echo '<form method="post" action="' . esc_url( $base ) . '"><input type="hidden" name="do" value="confirm"><button class="button button-primary button-hero">' . esc_html__( 'Money received', 'transfer-proof-for-woocommerce' ) . '</button></form>';
			echo '<details><summary>' . esc_html__( 'Ask for another proof', 'transfer-proof-for-woocommerce' ) . '</summary><form method="post" action="' . esc_url( $base ) . '"><input type="hidden" name="do" value="reject"><fieldset><legend>' . esc_html__( 'We’ll email this to the customer:', 'transfer-proof-for-woocommerce' ) . '</legend>';
			$first = true;
			foreach ( trpf_reasons() as $k => $r ) {
				echo '<label><input type="radio" name="reason" value="' . esc_attr( $k ) . '"' . checked( $first, true, false ) . '> ' . esc_html( $r ) . '</label>';
				$first = false;
			}
			echo '<label>' . esc_html__( 'Or write your own message', 'transfer-proof-for-woocommerce' ) . '<textarea name="own" rows="2" maxlength="300"></textarea></label></fieldset><button class="button">' . esc_html__( 'Send to customer', 'transfer-proof-for-woocommerce' ) . '</button></form></details>';
		}
	}
	/**
	 * End of one transfer card.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $back  "list" or "order".
	 */
	do_action( 'trpf_card_end', $order, $back );
	echo '</div></div>';
}

// Handle both buttons.
add_action(
	'admin_post_trpf_decide',
	function () {
		$id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- needed to check the nonce on the next line.
		check_admin_referer( 'trpf_decide_' . $id );
		$order = $id && current_user_can( TRPF_CAP ) ? wc_get_order( $id ) : false;
		if ( ! $order instanceof WC_Order ) {
			wp_die( esc_html__( 'You don’t have permission to confirm transfers. Ask a shop manager to help.', 'transfer-proof-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$do     = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$seen   = isset( $_GET['proof'] ) ? sanitize_key( wp_unslash( $_GET['proof'] ) ) : '';
		$latest = trpf_latest( $order );
		$result = 'late';
		if ( $latest && $latest['id'] !== $seen ) {
			$result = 'newer'; // The customer sent another file while this page was open.
		} elseif ( 'confirm' === $do && trpf_confirm( $order ) ) {
			$result = 'confirmed';
		} elseif ( 'reject' === $do ) {
			$all  = trpf_reasons();
			$key  = isset( $_REQUEST['reason'] ) ? sanitize_key( wp_unslash( $_REQUEST['reason'] ) ) : '';
			$own  = isset( $_POST['own'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['own'] ) ), 0, 300 ) : '';
			$text = '' !== $own ? $own : ( isset( $all[ $key ] ) ? $all[ $key ] : $all['unclear'] );
			if ( trpf_reject( $order, $text ) ) {
				$result = 'asked';
			}
		}
		$to = isset( $_GET['back'] ) && 'order' === $_GET['back'] ? $order->get_edit_order_url() : admin_url( 'admin.php?page=transfer-proof' );
		wp_safe_redirect( add_query_arg( array( 'trpf_done' => $result, 'trpf_order' => $id ), $to ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		exit;
	}
);

/**
 * Result message after a decision.
 */
function trpf_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
	$code  = isset( $_GET['trpf_done'] ) ? sanitize_key( wp_unslash( $_GET['trpf_done'] ) ) : '';
	$order = isset( $_GET['trpf_order'] ) && current_user_can( TRPF_CAP ) ? wc_get_order( absint( $_GET['trpf_order'] ) ) : false;
	// phpcs:enable
	if ( ! $code || ! $order instanceof WC_Order ) {
		return;
	}
	$n   = $order->get_order_number();
	$all = array(
		/* translators: %s: order number. */
		'confirmed' => array( 'success', __( 'Order #%s is paid. The customer has been told.', 'transfer-proof-for-woocommerce' ) ),
		/* translators: %s: order number. */
		'asked'     => array( 'success', __( 'We’ve asked the customer for another proof for order #%s.', 'transfer-proof-for-woocommerce' ) ),
		/* translators: %s: order number. */
		'late'      => array( 'warning', __( 'Order #%s was already dealt with, so nothing changed.', 'transfer-proof-for-woocommerce' ) ),
		/* translators: %s: order number. */
		'newer'     => array( 'warning', __( 'The customer sent a newer proof for order #%s. Please check that one.', 'transfer-proof-for-woocommerce' ) ),
	);
	if ( isset( $all[ $code ] ) ) {
		echo '<div class="notice notice-' . esc_attr( $all[ $code ][0] ) . ' is-dismissible"><p>' . esc_html( sprintf( $all[ $code ][1], $n ) ) . '</p>';
		do_action( 'trpf_notice_end', $order, $code );
		echo '</div>';
	}
}
add_action(
	'admin_notices',
	function () {
		$s = get_current_screen();
		if ( $s && wc_get_page_screen_id( 'shop-order' ) === $s->id ) {
			trpf_notice();
		}
	}
);
add_filter(
	'removable_query_args',
	function ( $a ) {
		return array_merge( $a, array( 'trpf_done', 'trpf_order' ) );
	}
);

/**
 * The Bank transfers screen.
 */
function trpf_screen() {
	/**
	 * Extra tabs for this screen: slug => label. Each is printed by the action trpf_tab_{slug}.
	 *
	 * @param array $tabs Tabs.
	 */
	$tabs = (array) apply_filters( 'trpf_tabs', array() );
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which tab to show.
	$tab  = isset( $tabs[ $tab ] ) ? $tab : '';
	echo '<div class="wrap trpf-wrap"><h1>' . esc_html__( 'Bank transfers', 'transfer-proof-for-woocommerce' ) . '</h1>';
	if ( $tabs ) {
		echo '<nav class="nav-tab-wrapper trpf-tabs">';
		foreach ( array( '' => __( 'Transfers', 'transfer-proof-for-woocommerce' ) ) + $tabs as $k => $label ) {
			$url = admin_url( 'admin.php?page=transfer-proof' . ( '' === $k ? '' : '&tab=' . $k ) );
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active" aria-current="page' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}
	if ( '' !== $tab ) {
		do_action( 'trpf_tab_' . $tab ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- starts with our prefix.
		echo '</div>';
		return;
	}
	$bacs     = WC()->payment_gateways()->payment_gateways();
	$bacs     = isset( $bacs['bacs'] ) ? $bacs['bacs'] : null;
	$accounts = array_filter(
		(array) get_option( 'woocommerce_bacs_accounts', array() ),
		function ( $a ) {
			return ! empty( $a['account_number'] ) || ! empty( $a['iban'] );
		}
	);
	$settings = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=bacs' );
	$waiting  = trpf_waiting_orders();

	trpf_notice();
	if ( array( 'bacs' ) === trpf_methods() && ( ! $bacs || 'yes' !== $bacs->enabled || ! $accounts ) ) {
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'One step left:', 'transfer-proof-for-woocommerce' ) . '</strong> ' . esc_html__( 'turn on Direct bank transfer and add your account details, so customers know where to pay.', 'transfer-proof-for-woocommerce' ) . '</p><p><a class="button button-primary" href="' . esc_url( $settings ) . '">' . esc_html__( 'Add your bank details', 'transfer-proof-for-woocommerce' ) . '</a></p></div>';
	}
	if ( $waiting ) {
		echo '<p class="trpf-lead">' . esc_html__( 'Check your bank account first, then press Money received. A receipt picture can be edited.', 'transfer-proof-for-woocommerce' ) . '</p><div class="trpf-list">';
		foreach ( $waiting as $o ) {
			trpf_card( $o, 'list' );
		}
		echo '</div>';
	} else {
		echo '<div class="trpf-empty"><h2>' . esc_html__( 'No transfers to check', 'transfer-proof-for-woocommerce' ) . '</h2><p>' . esc_html__( 'When a customer pays by bank transfer and sends a receipt, it will show here and we’ll email you.', 'transfer-proof-for-woocommerce' ) . '</p></div>';
	}

	$quiet = array_filter(
		wc_get_orders(
			array(
				'limit'          => 30,
				'status'         => array( 'on-hold' ),
				'payment_method' => trpf_methods(),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		),
		function ( $o ) {
			return 'waiting' !== trpf_state( $o );
		}
	);
	if ( $quiet ) {
		echo '<h2>' . esc_html__( 'Waiting for the customer', 'transfer-proof-for-woocommerce' ) . '</h2><table class="widefat striped trpf-quiet"><thead><tr><th>' . esc_html__( 'Order', 'transfer-proof-for-woocommerce' ) . '</th><th>' . esc_html__( 'Amount', 'transfer-proof-for-woocommerce' ) . '</th><th>' . esc_html__( 'Status', 'transfer-proof-for-woocommerce' ) . '</th>';
		$more = has_action( 'trpf_quiet_actions' );
		echo ( $more ? '<th>' . esc_html__( 'Remind the customer', 'transfer-proof-for-woocommerce' ) . '</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $quiet as $o ) {
			$when = $o->get_date_created() ? human_time_diff( $o->get_date_created()->getTimestamp() ) : '';
			/* translators: %s: time, for example "2 hours". */
			$text = 'rejected' === trpf_state( $o ) ? __( 'Asked for another proof', 'transfer-proof-for-woocommerce' ) : sprintf( __( 'No proof yet, ordered %s ago', 'transfer-proof-for-woocommerce' ), $when );
			echo '<tr><td><a href="' . esc_url( $o->get_edit_order_url() ) . '">' . esc_html( '#' . $o->get_order_number() . ' ' . $o->get_formatted_billing_full_name() ) . '</a></td><td>' . esc_html( trpf_total( $o ) ) . '</td><td>' . esc_html( apply_filters( 'trpf_quiet_status', $text, $o ) ) . '</td>';
			if ( $more ) {
				echo '<td class="trpf-acts">';
				do_action( 'trpf_quiet_actions', $o );
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

// Box on the order screen.
add_action(
	'add_meta_boxes',
	function ( $type, $thing ) {
		$screen = wc_get_page_screen_id( 'shop-order' );
		if ( $type !== $screen && 'shop_order' !== $type ) {
			return;
		}
		$order = $thing instanceof WP_Post ? wc_get_order( $thing->ID ) : $thing;
		if ( ! $order instanceof WC_Order || ! trpf_proofs( $order ) ) {
			return;
		}
		add_meta_box(
			'trpf-box',
			__( 'Proof of transfer', 'transfer-proof-for-woocommerce' ),
			function () use ( $order ) {
				trpf_card( $order, 'order' );
				$old = array_slice( array_reverse( trpf_proofs( $order ) ), 1 );
				if ( $old ) {
					echo '<p><strong>' . esc_html__( 'Earlier files', 'transfer-proof-for-woocommerce' ) . '</strong></p><ul>';
					foreach ( $old as $p ) {
						echo '<li><a target="_blank" rel="noopener" href="' . esc_url( trpf_file_link( $order, $p ) ) . '">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $p['time'] ) ) . '</a></li>';
					}
					echo '</ul>';
				}
			},
			$type,
			'side',
			'high'
		);
	},
	10,
	2
);

// Column in the order list.
$trpf_col = function ( $cols ) {
	$out = array();
	foreach ( $cols as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'order_status' === $k ) {
			$out['trpf'] = __( 'Transfer', 'transfer-proof-for-woocommerce' );
		}
	}
	return $out;
};
add_filter( 'manage_woocommerce_page_wc-orders_columns', $trpf_col );
add_filter( 'manage_edit-shop_order_columns', $trpf_col );
$trpf_cell = function ( $col, $o ) {
	if ( 'trpf' !== $col ) {
		return;
	}
	$o = $o instanceof WC_Order ? $o : wc_get_order( $o );
	if ( ! $o instanceof WC_Order || ! trpf_is_transfer( $o ) ) {
		return;
	}
	$state = trpf_state( $o );
	if ( 'waiting' === $state ) {
		echo '<a class="trpf-check" href="' . esc_url( admin_url( 'admin.php?page=transfer-proof' ) ) . '">' . esc_html__( 'Check receipt', 'transfer-proof-for-woocommerce' ) . '</a>';
	} elseif ( 'confirmed' === $state ) {
		esc_html_e( 'Confirmed', 'transfer-proof-for-woocommerce' );
	} elseif ( trpf_is_unpaid( $o ) ) {
		'rejected' === $state ? esc_html_e( 'Asked again', 'transfer-proof-for-woocommerce' ) : esc_html_e( 'No proof yet', 'transfer-proof-for-woocommerce' );
	}
};
add_action( 'manage_woocommerce_page_wc-orders_custom_column', $trpf_cell, 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', $trpf_cell, 10, 2 );
unset( $trpf_col, $trpf_cell );
