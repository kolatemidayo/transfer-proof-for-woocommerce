<?php
/**
 * Email classes.
 *
 * @package TransferProof
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared layout: greeting line, a sentence or two, and one button.
 */
abstract class TRPF_Email extends WC_Email {

	/**
	 * Sender name or reason.
	 *
	 * @var string
	 */
	public $detail = '';

	/**
	 * Paragraphs of the message.
	 *
	 * @return string[]
	 */
	abstract protected function lines();

	/**
	 * Button text and link.
	 *
	 * @return string[]
	 */
	abstract protected function button();

	/**
	 * Send it.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $detail Sender name or reason.
	 * @return bool Whether it was handed to the mail system.
	 */
	public function trigger( $order, $detail = '' ) {
		$sent = false;
		$this->setup_locale();
		$this->object                         = $order;
		$this->detail                         = $detail;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		if ( $this->customer_email ) {
			$this->recipient = $order->get_billing_email();
		}
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
		return $sent;
	}

	/**
	 * HTML version.
	 *
	 * @return string
	 */
	public function get_content_html() {
		if ( ! $this->object ) {
			return '';
		}
		list( $text, $url ) = $this->button();
		ob_start();
		do_action( 'woocommerce_email_header', $this->get_heading(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		foreach ( $this->lines() as $l ) {
			echo '<p>' . esc_html( $l ) . '</p>';
		}
		echo '<p><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#1c4ed8;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:6px">' . esc_html( $text ) . '</a></p>';
		do_action( 'woocommerce_email_footer', $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		return ob_get_clean();
	}

	/**
	 * Plain-text version.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		if ( ! $this->object ) {
			return '';
		}
		list( $text, $url ) = $this->button();
		return $this->get_heading() . "\n\n" . implode( "\n\n", $this->lines() ) . "\n\n" . $text . ': ' . esc_url_raw( $url ) . "\n";
	}
}

/**
 * To the shop: a proof has arrived.
 */
class TRPF_Email_New extends TRPF_Email {

	/**
	 * Set up.
	 */
	public function __construct() {
		$this->id           = 'trpf_new';
		$this->title        = __( 'Proof of transfer received', 'transfer-proof-for-woocommerce' );
		$this->description  = __( 'Tells the shop that a customer has sent proof of a bank transfer.', 'transfer-proof-for-woocommerce' );
		$this->placeholders = array( '{order_number}' => '' );
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Check a transfer for order #{order_number}', 'transfer-proof-for-woocommerce' );
	}

	/**
	 * Heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'A customer says they’ve paid', 'transfer-proof-for-woocommerce' );
	}

	/**
	 * Add the recipient field.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_slice( $this->form_fields, 0, 1, true ) + array(
			'recipient' => array(
				'title'       => __( 'Send to', 'transfer-proof-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Separate several email addresses with commas.', 'transfer-proof-for-woocommerce' ),
				'default'     => get_option( 'admin_email' ),
			),
		) + $this->form_fields;
	}

	/**
	 * Message.
	 *
	 * @return string[]
	 */
	protected function lines() {
		$o     = $this->object;
		$lines = array(
			/* translators: 1: customer name, 2: order number, 3: amount. */
			sprintf( __( '%1$s sent proof of payment for order #%2$s. The amount to look for is %3$s.', 'transfer-proof-for-woocommerce' ), $o->get_formatted_billing_full_name(), $o->get_order_number(), trpf_total( $o ) ),
		);
		if ( '' !== $this->detail ) {
			/* translators: %s: account name. */
			$lines[] = sprintf( __( 'Paid from an account named: %s', 'transfer-proof-for-woocommerce' ), $this->detail );
		}
		$lines[] = __( 'Check your bank account before you confirm. A receipt picture can be edited.', 'transfer-proof-for-woocommerce' );
		return $lines;
	}

	/**
	 * Button.
	 *
	 * @return string[]
	 */
	protected function button() {
		return array( __( 'Check this transfer', 'transfer-proof-for-woocommerce' ), admin_url( 'admin.php?page=transfer-proof' ) );
	}
}

/**
 * To the customer: please send another proof.
 */
class TRPF_Email_Again extends TRPF_Email {

	/**
	 * Set up.
	 */
	public function __construct() {
		$this->id             = 'trpf_again';
		$this->customer_email = true;
		$this->title          = __( 'Another proof of transfer needed', 'transfer-proof-for-woocommerce' );
		$this->description    = __( 'Asks the customer to send another proof, with your reason.', 'transfer-proof-for-woocommerce' );
		$this->placeholders   = array( '{order_number}' => '' );
		parent::__construct();
	}

	/**
	 * Subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'We need another proof of payment for order #{order_number}', 'transfer-proof-for-woocommerce' );
	}

	/**
	 * Heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Please send another proof of payment', 'transfer-proof-for-woocommerce' );
	}

	/**
	 * Message.
	 *
	 * @return string[]
	 */
	protected function lines() {
		return array(
			/* translators: %s: order number. */
			sprintf( __( 'We couldn’t confirm the transfer for your order #%s yet.', 'transfer-proof-for-woocommerce' ), $this->object->get_order_number() ),
			$this->detail,
			__( 'Your order is still saved. Send another proof and we’ll check again.', 'transfer-proof-for-woocommerce' ),
		);
	}

	/**
	 * Button.
	 *
	 * @return string[]
	 */
	protected function button() {
		return array( __( 'Send another proof', 'transfer-proof-for-woocommerce' ), trpf_order_link( $this->object ) );
	}
}
