<?php
/**
 * Clean up. Receipts stay with their orders, as they are payment records.
 *
 * @package TransferProof
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_transient( 'trpf_waiting' );
