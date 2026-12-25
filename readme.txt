=== Oonak Armenian Payments ===
Contributors: oonak
Tags: woocommerce, armenia, payment gateway, arca, idram
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

All-in-one Armenian payment gateways for WooCommerce: ACBA, Ameriabank, Inecobank, AraratBank, Converse, ArmEconomBank, Idram, Telcell & FastShift.

== Description ==

**Oonak Armenian Payments** is a modular, production-ready suite of Armenian bank card and e-wallet payment gateways for WooCommerce — built under [OonaTools](https://oonatools.oonak.ai). Accept ArCa, Visa, Mastercard, Idram, Rocket Line, Telcell Wallet, and FastShift from a single unified plugin with HPOS & Cart/Checkout Blocks compatibility, a central Transactions Ledger, and seamless HDM.TAX fiscal receipt integration.

= Included Payment Gateways (9 Providers) =

**Armenian Bank Card Gateways (ArCa / Visa / Mastercard):**

* **ACBA Bank (WAY4 e-Gateway)** — Full OpenWay Merchant CGI 3.5.3 integration supporting Direct Sale (`TRTYPE=1`), Pre-Authorization (`TRTYPE=0`) + Capture (`TRTYPE=21`), Full/Partial Refunds (`TRTYPE=24`), `P_SIGN` HMAC-SHA1/256/512 verification, EMV 3-D Secure v2 (`M_INFO`), and AMD / USD / EUR / RUB.
* **Ameriabank (vPOS 3.1)** — Official REST JSON API (`InitPayment`, `GetPaymentDetails`, `ConfirmPayment`, `CancelPayment`, `RefundPayment`) with 1-stage sale, 2-stage pre-authorization/capture, full & partial refunds, and AMD / USD / EUR / RUB.
* **Inecobank (Payment Gateway v1.3)** — REST API (`register.do`, `registerPreAuth.do`, `getOrderStatusExtended.do`, `deposit.do`, `reverse.do`, `refund.do`) with pre-authorization/capture, refunds, and AMD / USD / EUR / RUB.
* **AraratBank (ArCa / BPC IPay)** — BPC IPay REST integration with per-currency terminal credentials (AMD / USD / EUR / RUB), pre-authorization/capture, and refunds.
* **Converse Bank (ArCa / BPC IPay)** — BPC IPay REST integration with per-currency terminal credentials (AMD / USD / EUR / RUB), pre-authorization/capture, and refunds.
* **ArmEconomBank (ArCa / BPC IPay)** — BPC IPay REST integration with per-currency terminal credentials (AMD / USD / EUR / RUB), pre-authorization/capture, and refunds.

**Armenian E-Wallets & BNPL:**

* **Idram & Rocket Line** — Hosted Idram checkout (`GetPayment`) with `EDP_PRECHECK` validation, MD5 checksum verification, and Rocket Line BNPL support (AMD).
* **Telcell Wallet** — Hosted Telcell invoice (`PostInvoice`) with checksum-verified payment callbacks (AMD).
* **FastShift Wallet** — FastShift Merchant REST API with Bearer token authentication, webhook verification, and status polling (AMD).

= Built for Production =

* **Modern WooCommerce Ready**: Full support for WooCommerce High-Performance Order Storage (HPOS) and Cart & Checkout Blocks.
* **Unified Admin Hub & Transactions Ledger**: Manage all 9 gateways, inspect every charge/pre-auth/capture/refund, and filter by gateway, environment, or status under **WooCommerce -> Oonak Payments**.
* **Order Payment Metabox**: Capture pre-authorized payments, re-check gateway status, and view RRN / approval codes / masked PANs directly inside every WooCommerce order.
* **Security-First Architecture**: Signed return URLs, atomic order concurrency locks, strict amount/currency verification, enforced TLS certificate verification, masked credential fields, and `wp-config.php` constant overrides.
* **Diagnostics & Support Tools**: One-click Outbound Server IP checker (for bank IP whitelisting), UTC clock drift check, and SSL/PHP extension checks.
* **HDM.TAX Fiscal Integration**: Automatically maps online card/wallet payments for electronic fiscal receipts when used alongside the HDM.TAX WooCommerce plugin.
* **Multilingual Interface**: Ready for English, Armenian (`hy`), and Russian (`ru_RU`).

= External Services =

This plugin connects to the external Armenian bank and e-wallet payment gateways that the store administrator explicitly enables and configures under **WooCommerce -> Oonak Payments**. No external payment requests are sent for disabled gateways.

**Payment Gateways (configured per store):**

1. **ACBA Bank (WAY4 e-Gateway)** — `https://mpi.acba.am/cgi-bin/cgi_link` (Live) and `https://mpi-test.acba.am:8443/cgi-bin/cgi_link` (Test).
   * *Purpose*: Processes card payments, pre-authorizations, captures, and refunds via ACBA Bank's OpenWay WAY4 e-Gateway.
   * *Data sent*: Order ID, amount, currency, merchant/terminal identifiers, return URLs, HMAC signature (`P_SIGN`), and optional EMV 3DS v2 browser metadata (`M_INFO`).
   * *When*: When a customer checks out with ACBA Bank, or when an admin captures/refunds/checks an ACBA order.
   * *Provider policies*: [Terms of Service](https://acba.am/en/terms-of-services) | [Legal Acts & Regulations](https://acba.am/en/regulations)
2. **Ameriabank (vPOS 3.1)** — `https://services.ameriabank.am/VPOS` (Live) and `https://servicestest.ameriabank.am/VPOS` (Test).
   * *Purpose*: Processes card payments, pre-authorizations, captures, cancellations, and refunds via Ameriabank vPOS 3.1.
   * *Data sent*: Order ID, description, amount, currency, merchant credentials, return URL, and payment ID for status/capture/refund calls.
   * *When*: During Ameriabank checkout, return verification, capture, cancel, or refund.
   * *Provider policies*: [Terms and Conditions](https://ameriabank.am/en/terms) | [Privacy Policy](https://ameriabank.am/en/website-privacy-policy)
3. **Inecobank (Payment Gateway)** — `https://pg.inecoecom.am/payment/rest` (Live/Test).
   * *Purpose*: Processes card payments, pre-authorizations, captures, reversals, and refunds via Inecobank's payment gateway.
   * *Data sent*: Order number, amount, currency, language, return URL, merchant API credentials, and gateway order ID.
   * *When*: During Inecobank checkout, return verification, capture, reversal, or refund.
   * *Provider policies*: [Regulations & Terms](https://www.inecobank.am/en/useful-information/regulation) | [Privacy Policy](https://www.inecobank.am/en/useful-information/privacy-policy)
4. **ArCa / BPC IPay (AraratBank, Converse Bank, ArmEconomBank)** — `https://ipay.arca.am/payment/rest` (Live) and `https://ipaytest.arca.am:8445/payment/rest` (Test).
   * *Purpose*: Processes card payments, pre-authorizations, captures, reversals, and refunds through the Armenian Card (ArCa) BPC IPay processing center on behalf of the selected acquiring bank.
   * *Data sent*: Order number, amount, currency, language, return URL, bank merchant API credentials, and gateway order ID.
   * *When*: When a customer checks out with AraratBank, Converse Bank, or ArmEconomBank, or when an admin captures/refunds/checks status.
   * *Provider policies*:
     * ArCa: [Legal Documents](https://arca.am/documents) | [Privacy Policy](https://arca.am/privacy-policy)
     * AraratBank: [Regulations & Terms](https://www.araratbank.am/en/regulation/) | [Privacy Policy](https://www.araratbank.am/en/PrivacyPolicy/)
     * Converse Bank: [Terms](https://conversebank.am/en/terms/) | [Legal Acts](https://conversebank.am/en/legal-acts)
     * ArmEconomBank: [General Conditions & Tariffs](https://www.aeb.am/en/conditions-and-tariffs) | [Privacy Policy](https://www.aeb.am/en/privacy-policy)
5. **Idram & Rocket Line** — `https://banking.idram.am/Payment/GetPayment`.
   * *Purpose*: Processes Idram e-wallet and Rocket Line BNPL payments via Idram's hosted checkout and server callbacks.
   * *Data sent*: Merchant EDP account ID, bill number, order description, amount, language, and checkout return parameters.
   * *When*: When a customer pays with Idram / Rocket Line.
   * *Provider policies*: [Public Offer / Terms of Service](https://www.idram.am/page/37) | [Legal Acts](https://www.idram.am/page/4)
6. **Telcell Wallet** — `https://telcellmoney.am/invoices`.
   * *Purpose*: Processes Telcell Wallet invoice payments and receives checksum-verified payment callbacks.
   * *Data sent*: Merchant shop ID, invoice number, description, amount, currency, checksum, and customer email (if provided on the order).
   * *When*: When a customer pays with Telcell Wallet.
   * *Provider policies*: [Legal Acts & Terms](https://telcell.am/en/legal-acts) | [Privacy Policy (PDF)](https://telcell.am/media/2026/10/28/fbaa3415c8700e59157316bc4ca4528923778e33.pdf)
7. **FastShift Wallet** — `https://merchants.fastshift.am/api/en` (Live) and `https://test-merchants.fastshift.am/api/en` (Test).
   * *Purpose*: Registers FastShift Wallet payment orders and verifies payment status via the FastShift Merchant API.
   * *Data sent*: Order number, description, amount, callback/redirect URLs, and merchant Bearer token.
   * *When*: During FastShift checkout registration, webhook verification, or status check.
   * *Provider policies*: [Legal Acts & Terms](https://www.fastshift.am/en/legal-acts) | [Privacy Policy](https://www.fastshift.am/en/privacy-policy)

**Optional Admin Diagnostics Outbound IP Lookup:**

* **Cloudflare (`https://icanhazip.com`)** and **Amazon Web Services (`https://checkip.amazonaws.com`)** (fallback).
  * *Purpose*: Echoes back your web server's public outbound IPv4/IPv6 address so store administrators can provide it to Armenian banks that require merchant server IP whitelisting (such as ACBA Bank WAY4).
  * *Data sent*: No personal, customer, store, or order data is transmitted — only a plain HTTPS GET request from your web server so the endpoint returns the connecting server's public IP address.
  * *When*: **Only** when a store administrator manually clicks **Detect Server Outbound IP** under **WooCommerce -> Oonak Payments -> Diagnostics**. Never runs automatically, in the background, or on the storefront.
  * *Provider policies*:
    * Cloudflare (`icanhazip.com`): [Terms of Use](https://www.cloudflare.com/terms/) | [Privacy Policy](https://www.cloudflare.com/privacypolicy/)
    * Amazon Web Services (`checkip.amazonaws.com`): [AWS Service Terms](https://aws.amazon.com/service-terms/) | [AWS Privacy Notice](https://aws.amazon.com/privacy/)

= Trademarks =

ACBA Bank, Ameriabank, Inecobank, AraratBank, Converse Bank, ArmEconomBank, ArCa, Idram, Rocket Line, Telcell, FastShift, Visa, and Mastercard are trademarks or registered trademarks of their respective owners. Oonak Armenian Payments is an independent WooCommerce integration developed by Oonak.

== Installation ==

1. In WordPress Admin, go to **Plugins -> Add New**, search for **Oonak Armenian Payments**, click **Install Now**, and **Activate** (WooCommerce must be active).
2. Open **WooCommerce -> Oonak Payments -> Diagnostics** and click **Check Outbound IP** if your bank requires server IP whitelisting.
3. Open **WooCommerce -> Oonak Payments -> Payment Gateways** and click **Configure** on any Armenian bank or wallet you hold a merchant agreement with.
4. Enter your Test Mode credentials first, place a test order, and confirm the payment appears in **WooCommerce -> Oonak Payments -> Transactions**.
5. Switch the gateway environment to **Live**, enter your production credentials, and save changes.

== Screenshots ==

1. Unified Payment Gateways hub showing all 9 Armenian bank card and e-wallet gateways with live/test status indicators and supported currencies.
2. Gateway configuration screen with clear Test/Live mode isolation, callback URL copy buttons, and secure credential handling.
3. WooCommerce Checkout displaying Armenian bank card and e-wallet payment options with crisp brand logos and ArCa/Visa/Mastercard badges.
4. Transactions Ledger listing every charge, pre-authorization, capture, and refund across all gateways with filters and search.
5. WooCommerce Order Payment Metabox with one-click Pre-Authorization Capture, Check Status, RRN, approval code, and masked card details.
6. Built-in Diagnostics tab with Outbound Server IP detection, UTC clock drift check, SSL/PHP verification, and HPOS readiness.

== Frequently Asked Questions ==

= Do I need merchant agreements with the banks and wallets? =

Yes. This plugin connects your WooCommerce store directly to each Armenian bank or wallet API with no middleman fees. You must apply for e-commerce / vPOS credentials from each provider you choose to enable.

= Can I enable multiple Armenian payment gateways at the same time? =

Yes. You can enable any combination of the 9 included gateways simultaneously — for example, ACBA Bank for cards alongside Idram and Telcell Wallet. Only enabled gateways appear at checkout and send requests.

= Does it support WooCommerce HPOS and Cart/Checkout Blocks? =

Yes. Both `custom_order_tables` (High-Performance Order Storage) and `cart_checkout_blocks` are fully supported and declared.

= Does it support Pre-Authorization (2-stage payments) and Refunds? =

Yes. ACBA Bank (WAY4), Ameriabank (vPOS 3.1), Inecobank, AraratBank, Converse Bank, and ArmEconomBank all support both Direct Sale and Pre-Authorization + Capture (either manually from the Order Metabox or automatically on a chosen WooCommerce order status), as well as full and partial WooCommerce refunds.

= Can I store secret keys in wp-config.php instead of the database? =

Yes. All sensitive secrets support `wp-config.php` constant overrides (displayed right inside each gateway's settings screen) so production keys never have to live in the database.

= Does uninstalling the plugin delete my transaction history? =

No. By default, transaction logs remain in your database for accounting safety. If you want a complete cleanup before deleting the plugin, enable **Delete data on uninstall** under **WooCommerce -> Oonak Payments -> Global Settings**.

== Changelog ==

= 1.0.0 =
* Initial release with 9 Armenian payment gateways: ACBA Bank (WAY4 3.5.3), Ameriabank (vPOS 3.1), Inecobank (PG v1.3), AraratBank, Converse Bank, ArmEconomBank (BPC IPay), Idram & Rocket Line, Telcell Wallet, and FastShift Wallet.
* Full WooCommerce HPOS and Cart/Checkout Blocks support.
* Unified Admin Hub, Transactions Ledger, Order Payment Metabox, Diagnostics tool, HDM.TAX tender mapping, and English / Armenian (`hy`) / Russian (`ru_RU`) translations.
