# ZYCOM Order Guard & Courier Suite

> **100% Free, Zero-Bloat WooCommerce Fraud Protection, Abandoned Checkout Recovery, BD Courier DP% Smart Filter, and Pathao / Steadfast Courier Dispatch & Webhooks.**

[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![WooCommerce](https://img.shields.io/badge/WooCommerce-7.0%20--%209.5-96588A?logo=woocommerce&logoColor=white)](https://woocommerce.com/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![HPOS & Block Checkout](https://img.shields.io/badge/HPOS%20%26%20Block%20Checkout-Compatible-0F766E)](#)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](LICENSE)

Built for **Bangladeshi WooCommerce & Facebook/Page e-commerce stores** — stop fake COD orders, recover abandoned checkouts in real time, verify customer delivery ratios (**DP%**) automatically, and dispatch parcels to **Steadfast** & **Pathao** in one click.

---

## Download (Ready-to-Install WordPress ZIP)

- **Latest Release ZIP:** [Download `zycom-order-guard.zip` (v1.0.1)](https://github.com/mrzico69/zycom-order-guard/releases/latest/download/zycom-order-guard.zip)
- Or browse all releases on the [Releases Page](https://github.com/mrzico69/zycom-order-guard/releases).

---

## Tools & Features Included

| # | Tool / Module | What It Does |
|---|---|---|
| 1 | **Real-Time Incomplete Order Capture** | Captures customer name, phone, email, address, cart items, device type, IP, and UTM/Facebook (`_fbp`, `_fbc`) data live as shoppers type on Classic or Block Checkout. Auto-marks leads as `Recovered` when an order completes. |
| 2 | **1-Click WhatsApp Follow-Up & Order Convert** | Send pre-filled Bengali/English WhatsApp follow-up messages directly from the dashboard (`{name}`, `{brand}`, `{items}`, `{total}`) and convert any incomplete lead into a real WooCommerce order in one click. Includes CSV export. |
| 3 | **BD Courier DP% Checker & Order Column** | Integrates with `bdcourier.com` API (with local DB caching) to display each customer's delivery success percentage (**DP%**) and parcel breakdown (Steadfast, Pathao, RedX, etc.) right inside the WooCommerce Orders list and Order Edit sidebar. |
| 4 | **Phone Lookup Tool** | Dedicated admin lookup tool to check any 11-digit BD mobile number for live or cached BD Courier DP% + your own store's past order history (completed, cancelled, total spent). |
| 5 | **Smart DP% Order Filter (Block or SMS OTP)** | Automatically checks checkout phones against your minimum DP% threshold (default: `< 60%` with `>= 2` parcels) and either **blocks** high-risk COD orders or pops up an **SMS OTP Verification Modal** (supports BulkSMSBD, GreenWeb BD, or Custom HTTP URL). |
| 6 | **BD Phone Format Validator** | Normalizes Bengali digits (`০-৯`), `+880` / `880` prefixes, and enforces valid 11-digit Bangladeshi mobile numbers (`013`–`019`). |
| 7 | **VPN / Proxy Blocker** | Detects proxy headers, Cloudflare Tor (`T1`), and optional IP intelligence (`ip-api.com` free tier or `proxycheck.io`) to block or flag VPN checkouts. |
| 8 | **Repeat Order Cooldown & Flood Blocker** | Prevents duplicate/spam orders by enforcing a cooldown window (default: 30 minutes) and max active pending/processing orders per phone number. |
| 9 | **Auto-Blocklist & Fraud Risk Scoring** | Combines risk signals (VPN, repeat attempts, low DP%) and automatically blocks repeat offenders by phone (7 days) and IP (48 hours), plus manual Phone/IP blocklist & Fraud Guard logs. |
| 10 | **Steadfast & Pathao 1-Click Dispatch + Bulk Actions** | Send single orders from the Order Edit metabox or bulk-send multiple orders from the WooCommerce Orders list directly to **Steadfast** or **Pathao** (supports Pathao Sandbox & Live modes). |
| 11 | **Signed Courier Webhooks** | Built-in REST endpoints (`/wp-json/zycom/v1/webhook/steadfast` & `/wp-json/zycom/v1/webhook/pathao`) that verify signatures and auto-update WooCommerce order status to `Completed` or `Cancelled` on delivery/return. |
| 12 | **Multi-Site JSON Sync & AES-256-GCM Security** | All API keys & webhook secrets are encrypted at rest with AES-256-GCM. Export/import non-secret settings as JSON across multiple stores, and optionally emit signed central sync webhooks. |

---

## Installation (2 Minutes)

1. Download **[`zycom-order-guard.zip`](https://github.com/mrzico69/zycom-order-guard/releases/latest/download/zycom-order-guard.zip)**.
2. In your WordPress Admin Dashboard, go to **Plugins -> Add New -> Upload Plugin**.
3. Choose `zycom-order-guard.zip`, click **Install Now**, and then **Activate Plugin**.
   - *Requirement:* **WooCommerce** must be installed and active (`WordPress 6.0+`, `PHP 7.4+`, `WooCommerce 7.0+`).
4. You will see a new **ZYCOM Guard** menu in your WordPress sidebar.

---

## Step-by-Step Setup Guide

### Step 1: General & Incomplete Checkout Recovery
1. Open **ZYCOM Guard -> Settings & Sync**.
2. Set your **Brand / Page Name** (used in WhatsApp & SMS templates).
3. Keep **Real-Time Checkout Lead Capture** enabled.
4. Customize the **WhatsApp Follow-up Template** if needed (available variables: `{name}`, `{brand}`, `{items}`, `{total}`).

### Step 2: Connect BD Courier API & Smart DP% Filter
1. Get your Bearer API Token from [bdcourier.com](https://bdcourier.com).
2. Paste it into **BD Courier API Key (Bearer Token)**.
3. Set your thresholds:
   - **Cache (Hours):** `12` (saves API calls by caching phone checks in your DB)
   - **Min DP% Allowed:** `60` (customers below this % trigger your filter)
   - **Min Parcels:** `2` (avoids penalizing brand-new buyers)
4. Choose **Action When Below DP%**:
   - **Require SMS OTP Verification** *(Recommended)* — lets genuine low-DP customers verify via 6-digit SMS OTP.
   - **Block Checkout Immediately** — rejects orders below your DP% threshold.

### Step 3: Enable Fraud Protection & OTP SMS
1. Toggle on **Enforce 11-Digit BD Phone (013–019)**, **VPN / Proxy Blocker**, **Repeat Order Blocker**, and **Auto-Block High-Risk Users**.
2. *(Optional)* Choose a VPN detection provider (`Built-in Headers` is free with zero API key; `ip-api.com` also works free).
3. If using SMS OTP, select **BulkSMSBD**, **GreenWeb BD**, or **Custom HTTP URL** (supports `{phone}`, `{message}`, `{otp}`, `{api_key}` placeholders), enter your Sender ID & API key, and click **Save All Settings**.

### Step 4: Connect Steadfast & Pathao Courier Dispatch
1. **Steadfast:** Toggle **Enable Steadfast Courier**, paste your **API Key** and **Secret Key**, and optionally set a **Webhook Bearer Secret**.
2. **Pathao:** Toggle **Enable Pathao Courier**, enter your **Client ID**, **Client Secret**, **Username (Email)**, **Password**, and **Store ID**.
3. Copy the **Webhook URLs** shown inside Settings and paste them into your Steadfast / Pathao merchant portals so parcel status updates automatically complete or cancel WooCommerce orders.

---

## Daily Workflow (How to Use)

- **Recover Lost Sales:** Go to **ZYCOM Guard -> Incomplete Orders** to see live abandoned checkouts with customer DP% badges. Click **WhatsApp** to message them, or **Convert** to turn a lead into a WooCommerce order.
- **Check Any Number:** Go to **ZYCOM Guard -> Phone Lookup** and enter any `01XXXXXXXXX` number to inspect courier parcel history + local store orders.
- **Manage Blocked Buyers:** Go to **ZYCOM Guard -> Fraud & Blocklist** to review auto-blocked attackers, inspect Guard Logs, or manually block/unblock a phone number or IP.
- **Dispatch Parcels:** Open any WooCommerce Order and click **Send to Steadfast** / **Send to Pathao** in the sidebar metabox, or select multiple orders on the Orders page and use **Bulk Actions -> ZYCOM: Send to Steadfast / Pathao**.

---

## Security & Architecture

- **Encrypted Secrets:** API keys and webhook secrets are encrypted in `wp_options` using `AES-256-GCM` keyed from your WordPress salts (`ZYCOM_Crypto`).
- **HPOS & Block Checkout Ready:** Declares native compatibility with WooCommerce High-Performance Order Storage (`custom_order_tables`) and Checkout Blocks (`cart_checkout_blocks`).
- **Safe CSV Export:** Sanitizes formula-injection prefixes (`=`, `+`, `-`, `@`) on all exported cells.
- **Clean Uninstall:** Optionally drops custom tables (`wp_zycom_incomplete_orders`, `wp_zycom_blocklist`, `wp_zycom_fraud_logs`, `wp_zycom_courier_cache`) and settings on uninstall when `delete_data_on_uninstall` is enabled.
- **Lightweight Usage Check:** Sends only the site URL, site title, plugin/WP/WC/PHP versions, and active/inactive status on activation, deactivation, and daily heartbeat — zero customer, order, or API key data is ever transmitted.

---

## Author

Built by **Zico (ZYCOM)** — [@mrzico69](https://github.com/mrzico69)

Licensed under **GPLv2 or later**. See [LICENSE](LICENSE) for details.
