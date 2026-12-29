<?php
/**
 * Customer approval and credit controls.
 *
 * @package XPL_Purchase_Orders
 */

defined( 'ABSPATH' ) || exit;

/** Serialize credit reservations by customer and by any additional credit owner. */
final class XPL_PO_Credit {
	/** Only explicit approval unlocks purchase orders. */
	public static function approved( int $user_id ): bool {
		return $user_id > 0 && 'yes' === get_user_meta( $user_id, '_xpl_po_approved', true );
	}

	/** Use database session locks across PHP workers. Always release partially acquired sets. */
	public static function locked( array $keys, callable $callback ): mixed {
		global $wpdb;
		$keys = array_unique( $keys );
		sort( $keys, SORT_STRING );
		$held = array();
		try {
			foreach ( $keys as $key ) {
				$lock = hash( 'sha256', $wpdb->prefix . 'xpl_po:' . $key );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL connection locks must never be cached.
				$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
				if ( '1' !== (string) $acquired ) {
					throw new RuntimeException( esc_html__( 'Credit verification is busy. Please retry shortly.', 'xponential-labs-purchase-order-terms' ) );
				}
				$held[] = $lock;
			}
			return $callback();
		} finally {
			foreach ( array_reverse( $held ) as $lock ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release on this same database connection.
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}
		}
	}

	/** Compare integer minor units instead of floating point money. */
	public static function minor( $amount ): int {
		if ( ! is_numeric( $amount ) || (float) $amount < 0 || (float) $amount > 999999999999 ) {
			throw new RuntimeException( esc_html__( 'Invalid credit amount. Contact the store.', 'xponential-labs-purchase-order-terms' ) );
		}
		$places = wc_get_price_decimals();
		if ( $places > 6 || $places < 0 || PHP_INT_SIZE < 8 || ! preg_match( '/^\d{1,12}(?:\.\d*)?$/D', (string) $amount ) ) {
			throw new RuntimeException( esc_html__( 'This currency or amount cannot be verified. Contact the store.', 'xponential-labs-purchase-order-terms' ) );
		}
		$parts    = explode( '.', (string) $amount );
		$fraction = str_pad( $parts[1] ?? '', $places + 1, '0' );
		$minor    = ( (int) $parts[0] ) * ( 10 ** $places ) + (int) substr( $fraction, 0, $places );
		return $minor + ( (int) $fraction[ $places ] >= 5 ? 1 : 0 );
	}

	/** Enter only while all credit locks are held. */
	public static function validate( WC_Order $order, int $customer ): void {
		if ( ! self::approved( $customer ) || $customer !== $order->get_customer_id() ) {
			throw new RuntimeException( esc_html__( 'This account is not approved for purchase orders.', 'xponential-labs-purchase-order-terms' ) );
		}
		$limit = get_user_meta( $customer, '_xpl_po_limit', true );
		if ( '' !== $limit ) {
			$currency = get_user_meta( $customer, '_xpl_po_currency', true );
			$currency = $currency ? $currency : get_option( 'woocommerce_currency' );
			if ( $order->get_currency() !== $currency ) {
				throw new RuntimeException( esc_html__( 'The order currency differs from your credit currency.', 'xponential-labs-purchase-order-terms' ) );
			}
			$balance = self::minor( $order->get_total() );
			$page    = 1;
			do {
				$batch = wc_get_orders(
					array(
						'type'        => 'shop_order',
						'customer_id' => $customer,
						'status'      => array( 'wc-pending', 'wc-on-hold', 'wc-failed' ),
						'limit'       => 50,
						'page'        => $page++,
						'paginate'    => true,
						'orderby'     => 'ID',
						'order'       => 'ASC',
					)
				);
				if ( ! isset( $batch->orders, $batch->max_num_pages ) ) {
					throw new RuntimeException( esc_html__( 'Could not verify your open balance.', 'xponential-labs-purchase-order-terms' ) );
				}
				foreach ( $batch->orders as $prior ) {
					if ( $prior->get_id() === $order->get_id() || '' === (string) $prior->get_meta( '_xpl_po_number' ) || $prior->is_paid() || $prior->get_date_paid() ) {
						continue;
					}
					if ( $currency !== $prior->get_currency() ) {
						throw new RuntimeException( esc_html__( 'An open purchase order has a different currency. Contact the store.', 'xponential-labs-purchase-order-terms' ) );
					}
					$balance += max( 0, self::minor( $prior->get_total() ) - self::minor( $prior->get_total_refunded() ) );
				}
			} while ( $page <= $batch->max_num_pages );
			if ( $balance > self::minor( $limit ) ) {
				throw new RuntimeException( esc_html__( 'Your purchase order credit limit would be exceeded. Choose another payment method or contact the store.', 'xponential-labs-purchase-order-terms' ) );
			}
		}
		do_action( 'xpl_po_validate_credit', $order, $customer );
	}
}
