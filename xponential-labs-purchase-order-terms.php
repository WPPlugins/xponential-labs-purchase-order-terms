<?php
/**
 * Plugin Name:       Xponential Labs Purchase Order Terms
 * Description:       Let approved WooCommerce customers check out on purchase order terms, with customer credit limits, private PO files and due dates.
 * Version:           1.0.2
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 9.6
 * Author:            Xponential Labs
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       xponential-labs-purchase-order-terms
 *
 * @package XPL_Purchase_Orders
 */

defined( 'ABSPATH' ) || exit;

define( 'XPL_PO_VERSION', '1.0.2' );
define( 'XPL_PO_FILE', __FILE__ );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
				Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( $feature, XPL_PO_FILE, true );
			}
		}
	}
);

require_once __DIR__ . '/includes/class-xpl-po-credit.php';
require_once __DIR__ . '/includes/class-xpl-po-documents.php';
require_once __DIR__ . '/includes/class-xpl-po-admin.php';

add_filter(
	'woocommerce_payment_gateways',
	static function ( $gateways ) {
		require_once __DIR__ . '/includes/class-xpl-po-gateway.php';
		$gateways[] = 'XPL_PO_Gateway';
		return $gateways;
	}
);

add_action(
	'woocommerce_blocks_payment_method_type_registration',
	static function ( $registry ) {
		require_once __DIR__ . '/includes/class-xpl-po-blocks.php';
		$registry->register( new XPL_PO_Blocks() );
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		XPL_PO_Documents::init();
		XPL_PO_Admin::init();
	},
	20
);

/** Render the PO reference and due date in the order details and customer emails. */
function xpl_po_order_fields( $fields, $sent_to_admin, $order ) {
	$number = $order->get_meta( '_xpl_po_number' );
	if ( '' !== (string) $number ) {
		$fields['xpl_po_number'] = array(
			'label' => __( 'Purchase order', 'xponential-labs-purchase-order-terms' ),
			'value' => esc_html( $number ),
		);
		if ( ! $order->is_paid() && $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
			$fields['xpl_po_due'] = array(
				'label' => __( 'Payment due', 'xponential-labs-purchase-order-terms' ),
				'value' => wp_date( get_option( 'date_format' ), (int) $order->get_meta( '_xpl_po_due' ) ),
			);
		}
	}
	return $fields;
}
add_filter(
	'woocommerce_get_order_item_totals',
	static function ( $rows, $order ) {
		return $rows + xpl_po_order_fields( array(), false, $order );
	},
	10,
	2
);

// Show an optional upgrade link only on this plugin's row in the Plugins screen.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		if ( ! defined( 'XPL\\PurchaseOrdersPro\\VERSION' ) ) {
			$links['xpl_po_upgrade'] = '<a href="https://purchaseorders-license-server-production.up.railway.app/billing" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to Pro', 'xponential-labs-purchase-order-terms' ) . '</a>';
		}
		return $links;
	}
);
