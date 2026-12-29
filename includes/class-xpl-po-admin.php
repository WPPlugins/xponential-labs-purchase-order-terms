<?php
/**
 * Buyer approval and order administration.
 *
 * @package XPL_Purchase_Orders
 */

defined( 'ABSPATH' ) || exit;

final class XPL_PO_Admin {
	/** Register user and WooCommerce order screen controls. */
	public static function init(): void {
		add_action( 'edit_user_profile', array( self::class, 'profile' ) );
		add_action( 'show_user_profile', array( self::class, 'profile' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile' ) );
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save_order' ), 90 );
		add_action(
			'admin_init',
			static function () {
				wp_add_privacy_policy_content(
					'Xponential Labs Purchase Order Terms',
					esc_html__( 'We store purchase order references, payment terms and due dates with orders. Approved accounts also have a credit setting. Optional PDF files are available to authorized store staff until the order is erased or permanently deleted. Incomplete uploads expire after one hour.', 'xponential-labs-purchase-order-terms' )
				);
			}
		);
	}

	/** Buyer settings can be changed only by staff with permissions for that user. */
	private static function can_edit( int $customer ): bool {
		return $customer && current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_user', $customer );
	}

	/** Consent and spending cap. An empty cap and a zero cap have different meanings. */
	private static function controls( int $customer ): void {
		if ( ! self::can_edit( $customer ) ) {
			return;
		}
		?>
		<p><label><input type="checkbox" name="xpl_po_approved" value="yes" <?php checked( XPL_PO_Credit::approved( $customer ) ); ?>>
			<?php esc_html_e( 'Approve this buyer for purchase orders', 'xponential-labs-purchase-order-terms' ); ?></label></p>
		<p><label><?php esc_html_e( 'Credit limit', 'xponential-labs-purchase-order-terms' ); ?> (<?php echo esc_html( get_option( 'woocommerce_currency' ) ); ?>)
			<input type="number" name="xpl_po_limit" min="0" max="999999999999" step="any" value="<?php echo esc_attr( get_user_meta( $customer, '_xpl_po_limit', true ) ); ?>">
		</label></p>
		<p class="description"><?php esc_html_e( 'Leave blank for no cap. Zero prevents new credit.', 'xponential-labs-purchase-order-terms' ); ?></p>
		<?php
		wp_nonce_field( 'xpl_po_customer_' . $customer, 'xpl_po_customer_nonce', false );
	}

	/** Render profile fields. */
	public static function profile( $user ): void {
		if ( self::can_edit( $user->ID ) ) {
			echo '<h2>' . esc_html__( 'Purchase orders', 'xponential-labs-purchase-order-terms' ) . '</h2>';
			self::controls( $user->ID );
		}
	}

	/** Validate staff credentials and amount before writing any approval. */
	public static function save_profile( $customer ): void {
		if ( ! self::can_edit( (int) $customer ) || ! isset( $_POST['xpl_po_customer_nonce'], $_POST['xpl_po_limit'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['xpl_po_customer_nonce'] ) ), 'xpl_po_customer_' . $customer ) ) {
			return;
		}
		$approved = isset( $_POST['xpl_po_approved'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['xpl_po_approved'] ) );
		$limit    = sanitize_text_field( wp_unslash( $_POST['xpl_po_limit'] ) );
		if ( '' !== $limit && ( ! preg_match( '/^\d{1,12}(?:\.\d{1,6})?$/D', $limit ) || (float) $limit > 999999999999 || (float) $limit !== (float) wc_format_decimal( $limit, wc_get_price_decimals() ) ) ) {
			wp_die( esc_html__( 'Invalid purchase order credit limit. Use a nonnegative amount in store currency.', 'xponential-labs-purchase-order-terms' ) );
		}
		try {
			XPL_PO_Credit::locked(
				array( 'user_' . $customer ),
				static function () use ( $customer, $limit, $approved ) {
					update_user_meta( $customer, '_xpl_po_currency', get_option( 'woocommerce_currency' ) );
					update_user_meta( $customer, '_xpl_po_limit', $limit );
					update_user_meta( $customer, '_xpl_po_approved', $approved ? 'yes' : 'no' );
				}
			);
		} catch ( RuntimeException $error ) {
			wp_die( esc_html( $error->getMessage() ) );
		}
	}

	/** Register for the active HPOS or classic order screen. */
	public static function boxes(): void {
		$screen = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'xpl-po', __( 'Purchase order', 'xponential-labs-purchase-order-terms' ), array( self::class, 'box' ), $screen, 'side' );
	}

	/** HPOS passes WC_Order while the classic screen passes WP_Post. */
	public static function box( $object ): void {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_order', $order->get_id() ) ) {
			return;
		}
		$id = $order->get_id();
		if ( '' !== (string) $order->get_meta( '_xpl_po_number' ) ) {
			echo '<strong>' . esc_html( $order->get_meta( '_xpl_po_number' ) ) . '</strong>';
			echo '<p>' . esc_html__( 'Due', 'xponential-labs-purchase-order-terms' ) . ' ' . esc_html( wp_date( get_option( 'date_format' ), (int) $order->get_meta( '_xpl_po_due' ) ) ) . '</p>';
			if ( $order->get_meta( '_xpl_po_attached' ) ) {
				$link = wp_nonce_url( admin_url( 'admin-post.php?action=xpl_po_download&order_id=' . $id ), 'xpl_po_download_' . $id );
				echo '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'Download PO PDF', 'xponential-labs-purchase-order-terms' ) . '</a></p>';
			}
			if ( $order->has_status( array( 'on-hold', 'pending', 'failed' ) ) && ! $order->get_date_paid() ) {
				echo '<p><label><input type="checkbox" name="xpl_po_mark_paid" value="yes"> ' . esc_html__( 'Mark paid when I update this order', 'xponential-labs-purchase-order-terms' ) . '</label></p>';
			}
		}
		wp_nonce_field( 'xpl_po_order_' . $id, 'xpl_po_order_nonce', false );
		if ( self::can_edit( $order->get_customer_id() ) ) {
			echo '<hr><p><label><input type="checkbox" name="xpl_po_change_buyer" value="yes"> ' . esc_html__( 'Also save these buyer settings on update', 'xponential-labs-purchase-order-terms' ) . '</label></p>';
			self::controls( $order->get_customer_id() );
		}
	}

	/** Complete WooCommerce payment only upon explicit staff instruction. */
	public static function save_order( $id ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_order', $id ) || ! isset( $_POST['xpl_po_order_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['xpl_po_order_nonce'] ) ), 'xpl_po_order_' . $id ) ) {
			return;
		}
		$order = wc_get_order( $id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( isset( $_POST['xpl_po_change_buyer'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['xpl_po_change_buyer'] ) ) ) {
			self::save_profile( $order->get_customer_id() );
		}
		if ( isset( $_POST['xpl_po_mark_paid'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['xpl_po_mark_paid'] ) ) &&
			$order->get_meta( '_xpl_po_number' ) && ! $order->get_date_paid() && $order->has_status( array( 'on-hold', 'pending', 'failed' ) ) ) {
			if ( $order->payment_complete() ) {
				$order->add_order_note( __( 'Staff confirmed payment of this purchase order.', 'xponential-labs-purchase-order-terms' ), false, true );
			}
		}
	}
}
