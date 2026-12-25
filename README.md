# Oonak Armenian Payments for WooCommerce

Universal, modular WordPress & WooCommerce payment gateways suite for Armenian banks and digital wallets.

## Active Payment Gateways (9 Providers)

| Gateway | Gateway ID | Protocol | Currencies | Capabilities |
|---|---|---|---|---|
| **ACBA Bank (WAY4)** | `oonak_acba_way4` | WAY4 e-Gateway Merchant CGI 3.5.3 (HMAC `P_SIGN`, EMV 3DS v2) | AMD, USD, EUR, RUB | Direct Sale (`TRTYPE 1`), Pre-Auth (`TRTYPE 0`), Capture (`TRTYPE 21`), Refund/Reversal (`TRTYPE 24`), ArCa / Visa / Mastercard / AmEx |
| **Ameriabank (vPOS 3.1)** | `oonak_ameria_vpos` | vPOS 3.1 REST JSON API | AMD, USD, EUR, RUB | `InitPayment`, `GetPaymentDetails` verification & status check, Pre-Auth `ConfirmPayment`, `CancelPayment` (72h), `RefundPayment` |
| **Inecobank (vPOS / PG)** | `oonak_ineco` | Inecobank PG REST API v1.3 | AMD, USD, EUR, RUB | One-phase (`register.do`), Two-phase Pre-Auth (`registerPreAuth.do` + `deposit.do`), Reversal (`reverse.do`), Refund (`refund.do`), `getOrderStatusExtended.do` |
| **AraratBank (vPOS / IPay)** | `oonak_araratbank` | Armenian Card BPC IPay 1.55.1.0 REST | AMD, USD, EUR, RUB | One-phase (`register.do`), Two-phase Pre-Auth (`registerPreAuth.do` + `deposit.do`), Reversal (`reverse.do`), Refund (`refund.do`), 3DS2, Multi-currency accounts |
| **Converse Bank (vPOS / IPay)** | `oonak_conversebank` | Armenian Card BPC IPay 1.55.1.0 REST | AMD, USD, EUR, RUB | One-phase, Two-phase Pre-Auth & Capture, Reversal, Refund, 3DS2, Multi-currency accounts |
| **ArmEconomBank (AEB vPOS)** | `oonak_armeconombank` | Armenian Card BPC IPay 1.55.1.0 REST | AMD, USD, EUR, RUB | One-phase, Two-phase Pre-Auth & Capture, Reversal, Refund, 3DS2, Multi-currency accounts |
| **Idram & Rocket Line** | `oonak_idram` | Idram Merchant API (UTF-8 Form POST + signed `RESULT_URL`) | AMD | Two-step `EDP_PRECHECK=YES` + timing-safe MD5 `EDP_CHECKSUM` settlement |
| **Telcell Wallet** | `oonak_telcell` | Telcell WEB Protocol v1 (`PostInvoice`) | AMD | Signed `PostInvoice` (Base64 + MD5 `security_code`) + MD5 callback `checksum` verification |
| **FastShift Wallet** | `oonak_fastshift` | FastShift vPOS REST API (Bearer Token) | AMD | UUID order registration (`/vpos/order/register`) + authoritative status check (`/vpos/order/status/{uuid}`) |

## Key Features

- **Universal Provider Architecture (`Provider_Interface` + `Abstract_Gateway` + `Abstract_Arca_Ipay_Provider`)** — add new Armenian providers via `oonak_ap_register_providers` without duplicating WooCommerce, Blocks, Ledger, or Admin code.
- **WooCommerce HPOS & Cart/Checkout Blocks Ready** — full `custom_order_tables` and `cart_checkout_blocks` compatibility.
- **Unified Transaction Ledger (`wp_oonak_ap_transactions`)** — HPOS-independent audit table across all 9 providers.
- **Order Metabox Controls** — one-click **Capture Pre-Authorization** and live **Check Payment Status** right on WooCommerce orders.
- **Clean Checkout UX** — card-acquiring banks default to uniform `38×24` card badges (**ArCa · Visa · Mastercard**, plus **AmEx** on ACBA); wallets (**Idram**, **Telcell Wallet**, **FastShift**) display their official brand logos.
- **Security First** — timing-safe signature verification (`hash_equals`), `wp-config.php` constant overrides (`OONAK_AP_{SLUG}_{FIELD}`), automatic secret redaction in logs, zero third-party telemetry.

## Running Tests

```bash
php tests/run-tests.php
```

## License

GPL-2.0-or-later
