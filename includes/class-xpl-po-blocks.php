<?php
/**
 * Blocks payment method adapter.
 *
 * @package XPL_Purchase_Orders
 */

defined( 'ABSPATH' ) || exit;

final class XPL_PO_Blocks extends Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
	/** @var string Gateway identifier. */
	protected $name = 'xpl_po';

	/** Read the same settings used by the legacy checkout. */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_xpl_po_settings', array() );
	}

	/** Register only enabled methods. Actual authorization happens at checkout. */
	public function is_active() {
		return 'yes' === $this->get_setting( 'enabled', 'no' );
	}

	/** Load the payment component after WooCommerce and WordPress packages. */
	public function get_payment_method_script_handles() {
		XPL_PO_Documents::register();
		wp_register_script(
			'xpl-po-blocks',
			plugins_url( 'assets/blocks.js', XPL_PO_FILE ),
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-i18n', 'xpl-po-upload' ),
			XPL_PO_VERSION,
			true
		);
		wp_set_script_translations( 'xpl-po-blocks', 'xponential-labs-purchase-order-terms' );
		return array( 'xpl-po-blocks' );
	}

	/** Supply checkout display settings and an action-specific nonce. */
	public function get_payment_method_data() {
		$gateway = WC()->payment_gateways()->payment_gateways()[ $this->name ] ?? null;
		if ( ! $gateway instanceof XPL_PO_Gateway ) {
			return array( 'available' => false );
		}
		return array(
			'title'     => $gateway->get_title(),
			'terms'     => $gateway->terms(),
			'available' => $gateway->is_available(),
			'nonce'     => wp_create_nonce( 'xpl_po_submit' ),
			'supports'  => array( 'products' ),
		);
	}
}
