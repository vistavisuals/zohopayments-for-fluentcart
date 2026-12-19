=== Zoho Payments for FluentCart ===
Contributors: zohopayments
Tags: fluentcart, zoho payments, payment gateway, upi, checkout
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Accept Cards, UPI, Net Banking, Wallets (India) and Cards & ACH (US) in FluentCart via Zoho Payments with on-demand OAuth token caching.

== Description ==

**Zoho Payments for FluentCart** integrates Zoho Payments directly into FluentCart with dual-edition support for both **India (`zoho.in`)** and **United States (`zoho.com`)** accounts.

= Key Features =

* **Dual-Edition Support:** Supports both India (`zoho.in`) and US (`zoho.com`) editions with Live and Sandbox modes.
* **On-Demand OAuth 2.0 Token Caching:** Zero hourly cron jobs. Generates access tokens strictly when needed, caches them with mutex locking, and retries automatically on 401.
* **Embedded Zoho Checkout Widget:** Seamless modal checkout with accurate payment method tracking (`UPI`, `Card`, `Net Banking`, `Wallet`, `ACH`).
* **Admin Refunds & Webhook Reconciliation:** Process refunds from FluentCart and sync `payment.succeeded`, `payment.failed`, `refund.succeeded`, and `refund.failed` events via HMAC-SHA256 verified webhooks.
* **Multi-Platform Safe:** Tags sessions with `Method: FluentCart` and cleanly ignores events from other stores sharing the same Zoho account.
* **Order-Safe Uninstall:** Removes all Zoho credentials and plugin transients while preserving FluentCart orders and transactions.

= External Services =

This plugin connects to Zoho Payments services to authenticate your merchant account, initialize checkout sessions, verify transactions, and issue refunds:

* **Zoho Accounts OAuth 2.0 (`https://accounts.zoho.in` and `https://accounts.zoho.com`)** — Used during OAuth setup and on-demand token refresh (sends Client ID, Client Secret, authorization code/refresh token, and Redirect URI).
* **Zoho Payments REST API (`https://payments.zoho.in`, `https://paymentssandbox.zoho.in`, `https://payments.zoho.com`, `https://paymentssandbox.zoho.com`)** — Used for payment sessions, verification, and refunds (sends Account ID, amount, currency, Order ID, and refund details).
* **Zoho Payments Widget SDK (`https://static.zohocdn.com/zpay/zpay-js/v1/zpayments.js`)** — Loaded on checkout to render Zoho's PCI-compliant payment modal.
* **Legal:** [Zoho Terms of Service](https://www.zoho.com/terms.html) | [Zoho Privacy Policy](https://www.zoho.com/privacy.html)

= Source Code =

The complete, unminified `assets/checkout.js` is publicly maintained on GitHub:

* **Repository:** [https://github.com/vistavisuals/zohopayments-for-fluentcart](https://github.com/vistavisuals/zohopayments-for-fluentcart)

== Installation ==

1. Ensure **FluentCart** is installed and active.
2. Upload and activate this plugin from **Plugins → Add New**.
3. Go to **FluentCart → Settings → Payment Settings → Zoho Payments**.
4. Select your **Zoho Edition / Region** (India `zoho.in` or United States `zoho.com`).
5. Under the **Live** and/or **Test** credentials tab, enter your Account ID, API Key, Webhook Signing Key, OAuth Client ID, and OAuth Client Secret, then click **Save Settings**.
6. Register the displayed **Authorized Redirect URI** in your Zoho API Console ORG client, then click **Connect Zoho OAuth**.
7. Register the displayed **Webhook URL** in Zoho Payments under **Developer Space → Webhooks** and enable `payment.succeeded`, `payment.failed`, `refund.succeeded`, and `refund.failed`.

== Frequently Asked Questions ==

= Does this plugin support both India and US Zoho Payments accounts? =
Yes. Select India (`zoho.in`, INR) or United States (`zoho.com`, USD/international currencies) in the gateway settings.

= Does this plugin create hourly cron jobs for OAuth tokens? =
No. Access tokens are generated strictly on demand, cached with mutex locking, and automatically refreshed if expired or rejected with HTTP 401.

= Can I use the same Zoho Payments account across multiple stores? =
Yes. Every payment session and refund is tagged with `Method: FluentCart`, and webhook events from other platforms or stores are safely ignored.

= How do recurring subscriptions work? =
In **FluentCart → Settings → Store Settings → Subscriptions**, set Renewal Collection Method to **Store-managed billing (Manual Pay Link)** so customers can pay renewal invoices through Zoho Payments.

= Will uninstalling remove my orders or transactions? =
No. Uninstalling removes only this plugin's gateway settings, OAuth credentials, transients, and locks while keeping all FluentCart orders and transactions intact.

== Changelog ==

= 1.0 =
* Initial production release for FluentCart with India & US dual-edition support, on-demand OAuth caching, refunds, and HMAC-verified webhooks.
