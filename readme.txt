=== Xponential Labs Purchase Order Terms ===
Tags: woocommerce, purchase orders, payment gateway, wholesale, credit limits
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offer approved WooCommerce customers Net 15, 30 or 60 terms with private PO documents and customer credit limits.

== Description ==

Xponential Labs Purchase Order Terms adds a purchase order payment method to Checkout Blocks and classic WooCommerce checkout. Approve individual customer accounts, choose which payment terms to offer and set a credit limit in store currency. The gateway places orders on hold, records the PO reference and calculates a due date from acceptance in the store time zone. Staff can download the buyer's PDF and mark an order paid from the order screen.

The plugin is free and works without a license, external account or tracking service. It supports WooCommerce high-performance order storage (HPOS). No card data is collected. A purchase order represents an agreement to pay later. Confirm the customer's creditworthiness and receipt of payment before fulfilling orders.

= Pro add-on =

An optional separate Pro add-on provides shared credit limits for groups of customers, PDF invoices attached to order emails, automatic payment reminders, and aging reports exported as CSV. It costs USD $19 per month for one site or USD $49 per month for up to ten sites. Both plans renew monthly until canceled. [View or purchase Pro](https://purchaseorders-license-server-production.up.railway.app/billing).

== Installation ==

1. Ensure WooCommerce 9.6 or later is active. Use a MySQL or MariaDB database with named lock support and a single primary connection.
2. Upload the plugin directory or ZIP and activate Xponential Labs Purchase Order Terms.
3. In WooCommerce > Settings > Payments, enable Purchase order and select available terms.
4. In Users > Edit User, approve a buyer, enter their credit limit and save. An empty limit permits uncapped orders. A zero limit blocks new credit.
5. Sign in as the approved customer and complete checkout with a PO number. Confirm the order is on hold.
6. Once payment has cleared, check Mark paid in the Purchase order box and update the order.

== Frequently Asked Questions ==

= Which orders count toward the credit limit? =

The gateway checks unpaid pending, failed and on-hold purchase orders for the same customer, net of refunds. It adds the full new order total including taxes and shipping. It refuses mixed-currency exposure when a limit is configured. Approval is account-specific. Staff changes to orders outside checkout do not run the checkout credit test. After changing your store currency, review existing account limits before accepting orders.

= How are PO attachments handled? =

The optional PDF must be 1 MB or smaller. The upload checks PDF markers, rejects common active content and uses a logged-in, nonce-protected endpoint. These checks cannot guarantee a file is safe to open. Use a secured PDF viewer. Pending files expire in an hour, and uploading a new file replaces the customer's previous pending upload. Accepted PDFs are stored in non-autoloaded database options, accessible to staff with order-management rights through a protected download. No public media link is created.

= What personal information is retained? =

Approval and limit settings are stored in user metadata. The PO number, terms and due date are stored on the order. The WooCommerce order anonymization workflow removes the reference and attachment. Permanent order deletion also removes the PDF. Deactivating or removing the plugin leaves business records intact. Delete records according to your store's retention obligations while the plugin is active.

= Can guests place purchase orders? =

No. Customers must sign in to an approved account. Existing order payment pages cannot be used to replace an unpaid balance with another purchase order.

= Who provides support? =

Xponential Labs. Use the plugin's WordPress.org support forum without sharing private customer documents.

= Is there a Pro version? =

Yes. The optional Pro add-on adds shared company credit limits, PDF invoices, payment reminders and CSV aging reports. Single site costs USD $19 per month and Agency covers up to ten sites for USD $49 per month. See the [Pro plans](https://purchaseorders-license-server-production.up.railway.app/billing). All features listed for this free plugin remain available without Pro.

== Changelog ==

= 1.0.2 =
* Add information about the optional Pro add-on.


= 1.0.1 =
* Update the plugin name, translation domain and support instructions.

= 1.0.0 =
* Initial release with Checkout Blocks, classic checkout, customer approvals, credit controls, optional PDF uploads and HPOS order management.

== Upgrade Notice ==

= 1.0.2 =
Adds information about the optional Pro add-on. All free features remain unchanged.
