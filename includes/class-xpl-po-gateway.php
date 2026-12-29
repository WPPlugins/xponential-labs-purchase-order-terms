<?php
/**
 * Purchase order gateway for classic and block checkout.
 *
 * @package XPL_Purchase_Orders
 */

defined( 'ABSPATH' ) || exit;

/** Place approved orders on hold until the merchant records payment. */
final class XPL_PO_Gateway extends WC_Payment_Gateway {
	/** Configure gateway settings. */
	public function __construct() {
		$this->id                 = 'xpl_po';
		$this->has_fields         = true;
		$this->method_title       = __( 'Purchase order', 'xponential-labs-purchase-order-terms' );
		$this->method_description = __( 'Approve buyers in Users → Edit User. Orders remain on hold until payment is recorded.', 'xponential-labs-purchase-order-terms' );
		$this->supports           = array( 'products' );
		$this->form_fields        = array(
			'enabled' => array(
				'title'   => __( 'Enable purchase orders', 'xponential-labs-purchase-order-terms' ),
				'type'    => 'checkbox',
				'label'   => __( 'Offer this method to approved customers.', 'xponential-labs-purchase-order-terms' ),
				'default' => 'no',
			),
			'title'   => array(
				'title'   => __( 'Checkout title', 'xponential-labs-purchase-order-terms' ),
				'type'    => 'text',
				'default' => $this->method_title,
			),
			'terms'   => array(
				'title'   => __( 'Available terms', 'xponential-labs-purchase-order-terms' ),
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'options' => array(
					'15' => __( 'Net 15', 'xponential-labs-purchase-order-terms' ),
					'30' => __( 'Net 30', 'xponential-labs-purchase-order-terms' ),
					'60' => __( 'Net 60', 'xponential-labs-purchase-order-terms' ),
				),
				'default' => array( '15', '30', '60' ),
			),
		);
		$this->init_settings();
		$this->enabled = $this->get_option( 'enabled' );
		$this->title   = wp_strip_all_tags( $this->get_option( 'title' ) );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/** Limit supported terms even when a setting is altered externally. */
	public function terms(): array {
		return array_values( array_intersect( array( '30', '15', '60' ), (array) $this->get_option( 'terms' ) ) );
	}

	/** Never finance a previous debt with a new purchase order. */
	public function is_available() {
		return parent::is_available() && ! is_wc_endpoint_url( 'order-pay' ) && $this->terms() && XPL_PO_Credit::approved( get_current_user_id() );
	}

	/** Render a classic checkout payment panel. */
	public function payment_fields() {
		?>
		<p class="form-row form-row-wide">
			<label for="xpl_po_number"><?php esc_html_e( 'Purchase order number', 'xponential-labs-purchase-order-terms' ); ?> *</label>
			<input class="input-text" id="xpl_po_number" name="xpl_po_number" aria-required="true" maxlength="64" autocomplete="off">
		</p>
		<p class="form-row form-row-wide">
			<label for="xpl_po_terms"><?php esc_html_e( 'Payment terms', 'xponential-labs-purchase-order-terms' ); ?></label>
			<select id="xpl_po_terms" name="xpl_po_terms">
				<?php foreach ( $this->terms() as $term ) : ?>
					<option value="<?php echo esc_attr( $term ); ?>"><?php /* translators: %s: Number of days until due. */ echo esc_html( sprintf( __( 'Net %s days', 'xponential-labs-purchase-order-terms' ), $term ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="form-row form-row-wide">
			<label for="xpl_po_pdf"><?php esc_html_e( 'Optional PO document (PDF, up to 1 MB)', 'xponential-labs-purchase-order-terms' ); ?></label>
			<input type="file" id="xpl_po_pdf" accept=".pdf,application/pdf">
			<span id="xpl_po_upload_status" role="status"></span>
			<button type="button" id="xpl_po_clear" hidden><?php esc_html_e( 'Remove file', 'xponential-labs-purchase-order-terms' ); ?></button>
		</p>
		<input type="hidden" id="xpl_po_file" name="xpl_po_file" value="">
		<?php
		wp_nonce_field( 'xpl_po_submit', 'xpl_po_nonce', false );
	}

	/** Shared data validation. WooCommerce forwards Checkout Blocks paymentMethodData to POST. */
	private function submitted(): array {
		if ( ! isset( $_POST['xpl_po_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['xpl_po_nonce'] ) ), 'xpl_po_submit' ) ) {
			throw new RuntimeException( esc_html__( 'Checkout session expired. Refresh and try again.', 'xponential-labs-purchase-order-terms' ) );
		}
		$number = isset( $_POST['xpl_po_number'] ) ? sanitize_text_field( wp_unslash( $_POST['xpl_po_number'] ) ) : '';
		$term   = isset( $_POST['xpl_po_terms'] ) ? sanitize_text_field( wp_unslash( $_POST['xpl_po_terms'] ) ) : '';
		$file   = isset( $_POST['xpl_po_file'] ) ? sanitize_text_field( wp_unslash( $_POST['xpl_po_file'] ) ) : '';
		if ( ! preg_match( '~^[\pL\pN][\pL\pN ./_\#-]{0,63}$~uD', $number ) ) {
			throw new RuntimeException( esc_html__( 'Enter a PO number starting with a letter or digit. Use up to 64 letters, digits, spaces or . / _ # - characters.', 'xponential-labs-purchase-order-terms' ) );
		}
		if ( ! in_array( $term, $this->terms(), true ) ) {
			throw new RuntimeException( esc_html__( 'Select a valid payment term.', 'xponential-labs-purchase-order-terms' ) );
		}
		if ( '' !== $file ) {
			XPL_PO_Documents::pending( $file );
		}
		return array( $number, (int) $term, $file );
	}

	/** Fail early in both classic checkout and the Store API legacy adapter. */
	public function validate_fields() {
		try {
			$this->submitted();
			return true;
		} catch ( RuntimeException $error ) {
			wc_add_notice( esc_html( $error->getMessage() ), 'error' );
			return false;
		}
	}

	/** Revalidate fresh customer credit while holding all required locks. */
	public function process_payment( $order_id ) {
		try {
			if ( ! $this->is_available() ) {
				throw new RuntimeException( esc_html__( 'Purchase orders are unavailable for this account.', 'xponential-labs-purchase-order-terms' ) );
			}
			list( $number, $days, $file ) = $this->submitted();
			$customer = get_current_user_id();
			$keys     = apply_filters( 'xpl_po_credit_keys', array( 'user_' . $customer ), $customer );
			$keys[]   = 'user_' . $customer;
			$order    = XPL_PO_Credit::locked(
				$keys,
				static function () use ( $customer, $order_id, $number, $days, $file, $keys ) {
					$order = wc_get_order( $order_id );
					if ( ! $order instanceof WC_Order || ! $order->has_status( array( 'pending', 'failed' ) ) || '' !== (string) $order->get_meta( '_xpl_po_number' ) || $order->get_date_paid() || 'xpl_po' !== $order->get_payment_method() ) {
						throw new RuntimeException( esc_html__( 'This order cannot accept another purchase order submission.', 'xponential-labs-purchase-order-terms' ) );
					}
					wp_cache_delete( $customer, 'user_meta' );
					$current_keys = apply_filters( 'xpl_po_credit_keys', array( 'user_' . $customer ), $customer );
					if ( array_diff( $current_keys, $keys ) ) {
						throw new RuntimeException( esc_html__( 'Account settings changed. Please retry.', 'xponential-labs-purchase-order-terms' ) );
					}
					XPL_PO_Credit::validate( $order, $customer );
					$due = current_datetime()->modify( '+' . $days . ' days' )->setTime( 23, 59, 59 );
					$order->update_meta_data( '_xpl_po_number', $number );
					$order->update_meta_data( '_xpl_po_terms', $days );
					$order->update_meta_data( '_xpl_po_due', $due->getTimestamp() );
					if ( '' !== $file ) {
						XPL_PO_Documents::attach( $order, $file );
					}
					$order->set_status( 'on-hold', __( 'Purchase order accepted. Awaiting payment.', 'xponential-labs-purchase-order-terms' ) );
					$order->save();
					if ( '' !== $file ) {
						XPL_PO_Documents::consume();
					}
					return $order;
				}
			);
		} catch ( Throwable $error ) {
			$message = $error instanceof RuntimeException ? $error->getMessage() : __( 'Unable to confirm your order. Contact the store before retrying.', 'xponential-labs-purchase-order-terms' );
			wc_add_notice( esc_html( $message ), 'error' );
			return array( 'result' => 'failure' );
		}
		do_action( 'xpl_po_accepted', $order );
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
