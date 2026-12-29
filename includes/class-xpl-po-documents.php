<?php
/**
 * Private PO documents. Files are never served from public uploads.
 *
 * @package XPL_Purchase_Orders
 */

defined( 'ABSPATH' ) || exit;

final class XPL_PO_Documents {
	const MAX_BYTES = 1048576;

	/** Register upload, download and deletion handlers. */
	public static function init(): void {
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'xpl-po/v1',
					'/document',
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'permission_callback' => static function () {
							return current_user_can( 'read' ) && XPL_PO_Credit::approved( get_current_user_id() );
						},
						'callback'            => array( self::class, 'upload' ),
					)
				);
			}
		);
		add_action( 'wp_enqueue_scripts', array( self::class, 'scripts' ) );
		add_action( 'admin_post_xpl_po_download', array( self::class, 'download' ) );
		add_action( 'woocommerce_delete_order', array( self::class, 'remove' ) );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( self::class, 'erase' ) );
	}

	/** Checkout JavaScript is served locally. */
	public static function scripts(): void {
		if ( ! is_checkout() || ! XPL_PO_Credit::approved( get_current_user_id() ) ) {
			return;
		}
		self::register();
		wp_enqueue_script( 'xpl-po-upload' );
	}

	/** Both checkout UIs share a single upload helper. */
	public static function register(): void {
		if ( wp_script_is( 'xpl-po-upload', 'registered' ) ) {
			return;
		}
		wp_register_script( 'xpl-po-upload', plugins_url( 'assets/upload.js', XPL_PO_FILE ), array( 'jquery', 'wp-i18n' ), XPL_PO_VERSION, true );
		wp_set_script_translations( 'xpl-po-upload', 'xponential-labs-purchase-order-terms' );
		wp_localize_script(
			'xpl-po-upload',
			'xplPoUpload',
			array(
				'url'   => rest_url( 'xpl-po/v1/document' ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'max'   => self::MAX_BYTES,
			)
		);
	}

	/** Accept binary PDF only. Neither supplied MIME type nor extension is sufficient. */
	public static function upload( WP_REST_Request $request ) {
		$bytes = $request->get_body();
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'xpl_po_unauthorized', __( 'Refresh checkout and try again.', 'xponential-labs-purchase-order-terms' ), array( 'status' => 403 ) );
		}
		if ( strlen( $bytes ) > self::MAX_BYTES || 'application/pdf' !== $request->get_header( 'content-type' ) ||
			! preg_match( '/^%PDF-[12]\.\d\s/', $bytes ) || ! str_ends_with( rtrim( $bytes ), '%%EOF' ) ||
			! str_contains( $bytes, 'startxref' ) || ! str_contains( $bytes, 'endobj' ) ||
			preg_match( '~/(?:JavaScript|JS|OpenAction|Launch|EmbeddedFile|RichMedia|XFA|Encrypt)\b|<\?php~i', $bytes ) ||
			( class_exists( 'finfo' ) && 'application/pdf' !== ( new finfo( FILEINFO_MIME_TYPE ) )->buffer( $bytes ) ) ) {
			return new WP_Error( 'xpl_po_invalid_pdf', __( 'Upload a standard, unencrypted PDF up to 1 MB without scripts or embedded attachments.', 'xponential-labs-purchase-order-terms' ), array( 'status' => 400 ) );
		}
		$token = wp_generate_password( 48, false );
		$data  = array(
			'token' => $token,
			'file'  => base64_encode( $bytes ),
		);
		if ( ! set_transient( 'xpl_po_pending_' . get_current_user_id(), $data, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'xpl_po_storage', __( 'Upload could not be saved.', 'xponential-labs-purchase-order-terms' ), array( 'status' => 503 ) );
		}
		return rest_ensure_response( array( 'token' => $token ) );
	}

	/** Require a fresh token bound to the submitting user. */
	public static function pending( string $token ): string {
		$data = get_transient( 'xpl_po_pending_' . get_current_user_id() );
		if ( ! is_array( $data ) || ! hash_equals( $data['token'], $token ) ) {
			throw new RuntimeException( esc_html__( 'Document upload expired or incomplete. Upload again or remove the document.', 'xponential-labs-purchase-order-terms' ) );
		}
		return $data['file'];
	}

	/** Store outside order metadata and the public media library. */
	public static function attach( WC_Order $order, string $token ): void {
		$key  = 'xpl_po_doc_' . $order->get_id();
		$data = self::pending( $token );
		if ( ! update_option( $key, $data, false ) && get_option( $key ) !== $data ) {
			throw new RuntimeException( esc_html__( 'Could not attach the document. Please retry.', 'xponential-labs-purchase-order-terms' ) );
		}
		$order->update_meta_data( '_xpl_po_attached', 'yes' );
	}

	/** Remove the pending copy after the order is saved. */
	public static function consume(): void {
		delete_transient( 'xpl_po_pending_' . get_current_user_id() );
	}

	/** Purge a document when the matching order is permanently removed. */
	public static function remove( $order_id ): void {
		delete_option( 'xpl_po_doc_' . absint( $order_id ) );
	}

	/** Follow WooCommerce's personal data removal workflow. */
	public static function erase( $order ): void {
		if ( $order instanceof WC_Order ) {
			self::remove( $order->get_id() );
			$order->delete_meta_data( '_xpl_po_attached' );
			$order->delete_meta_data( '_xpl_po_number' );
			$order->save_meta_data();
		}
	}

	/** Force download only for staff with access to this order. */
	public static function download(): void {
		$id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'xpl_po_download_' . $id );
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_order', $id ) ) {
			wp_die( esc_html__( 'Access denied.', 'xponential-labs-purchase-order-terms' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		$data  = get_option( 'xpl_po_doc_' . $id );
		if ( ! $order || ! $order->get_meta( '_xpl_po_attached' ) || ! $data ) {
			wp_die( esc_html__( 'Document no longer available.', 'xponential-labs-purchase-order-terms' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="PO-' . absint( $id ) . '.pdf"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Security-Policy: sandbox' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A binary PDF attachment cannot be HTML-escaped.
		echo base64_decode( $data, true );
		exit;
	}
}
