# ZYCOM Order Guard & Courier Suite

> **100% Free, Zero-Bloat WooCommerce Fraud Protection, Abandoned Checkout Recovery, BD Courier DP% Smart Filter, SMS OTP Verification, and Pathao / Steadfast Courier Dispatch & Webhooks.**

[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![WooCommerce](https://img.shields.io/badge/WooCommerce-7.0%20--%209.5-96588A?logo=woocommerce&logoColor=white)](https://woocommerce.com/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![HPOS & Block Checkout](https://img.shields.io/badge/HPOS%20%26%20Block%20Checkout-Compatible-0F766E)](#)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](LICENSE)

Built for **Bangladeshi WooCommerce & Facebook/Page e-commerce stores** — stop fake COD orders, recover abandoned checkouts in real time, verify customer delivery ratios (**DP%**) automatically, and dispatch parcels to **Steadfast** & **Pathao** in one click.

---

## Table of Contents

- [Download (Ready-to-Install ZIP)](#download-ready-to-install-zip)
- [Tools & Features Included](#tools--features-included)
- [Installation (2 Minutes)](#installation-2-minutes)
- [Step-by-Step Setup Guide](#step-by-step-setup-guide)
- [How to Use Every Page & Tool](#how-to-use-every-page--tool)
- [Webhook Setup (Auto-Complete & Auto-Cancel)](#webhook-setup-auto-complete--auto-cancel)
- [Multi-Site Settings Sync](#multi-site-settings-sync)
- [Troubleshooting & FAQ](#troubleshooting--faq)
- [Security & Privacy](#security--privacy)

---

## Download (Ready-to-Install ZIP)

- **Latest Release ZIP:** [Download `zycom-order-guard.zip` (v1.0.2)](https://github.com/mrzico69/zycom-order-guard/releases/latest/download/zycom-order-guard.zip)
- **All Releases:** [GitHub Releases Page](https://github.com/mrzico69/zycom-order-guard/releases)

> **Tip:** Always download `zycom-order-guard.zip` from **Releases** (not GitHub's *Code -> Download ZIP*), so WordPress installs it cleanly without folder-renaming issues.

---

## Tools & Features Included

| # | Tool / Module | What It Does |
|---|---|---|
| 1 | **Real-Time Incomplete Order Capture** | Captures customer name, phone, email, address, cart items, device type, IP, and `_fbp`/`_fbc`/UTM tracking live as shoppers type on Classic or Block Checkout. Auto-marks leads as `Recovered` if the order finishes. |
| 2 | **1-Click WhatsApp Follow-Up & Order Convert** | Send pre-filled Bengali/English WhatsApp follow-up messages (`{name}`, `{brand}`, `{items}`, `{total}`) directly from the dashboard and convert any lead into a real WooCommerce order in 1 click. Includes CSV export. |
| 3 | **BD Courier DP% Checker & Order Column** | Queries `bdcourier.com` API (cached in DB) and shows each buyer's delivery success percentage (**DP%**) and parcel breakdown (Steadfast, Pathao, RedX, etc.) inside the WooCommerce Orders list and Order Edit sidebar. |
| 4 | **Phone Lookup Tool** | Check any 11-digit BD mobile number (`013`–`019`) for live or cached BD Courier DP% plus your own store's past orders (completed, cancelled, total spent). |
| 5 | **Smart DP% Order Filter (Block or SMS OTP)** | Checks checkout phones against your minimum DP% threshold (default: `< 60%` with `>= 2` parcels) and either **blocks** risky COD orders or triggers a **6-digit SMS OTP Verification Modal**. |
| 6 | **BD Phone Format Validator** | Normalizes Bengali digits (`০-৯`) and `+880` / `880` prefixes, and enforces valid 11-digit Bangladeshi mobile numbers (`013`–`019`). |
| 7 | **VPN / Proxy Blocker** | Detects proxy headers, Cloudflare Tor (`T1`), and optional IP intelligence (`ip-api.com` free tier or `proxycheck.io`) to block or flag VPN checkouts. |
| 8 | **Repeat Order Cooldown & Flood Blocker** | Blocks spam/duplicate orders using a cooldown window (default: `30` minutes) and max active pending/processing orders per phone number (default: `2`). |
| 9 | **Auto-Blocklist & Fraud Risk Scoring** | Combines fraud signals (VPN `+50`, Repeat `+40`, Low DP% `+45`) and auto-blocks repeat offenders by phone (7 days) and IP (48 hours) when risk score reaches your threshold (default: `75`). |
| 10 | **Steadfast & Pathao 1-Click + Bulk Dispatch** | Send single orders from the Order Edit sidebar or bulk-send multiple orders from WooCommerce **Orders** directly to **Steadfast** or **Pathao** (supports Pathao Sandbox & Live). |
| 11 | **Signed Courier Webhooks** | REST endpoints (`/wp-json/zycom/v1/webhook/steadfast` & `/wp-json/zycom/v1/webhook/pathao`) verify webhook secrets and auto-update WooCommerce order status to `Completed` or `Cancelled`. |
| 12 | **Multi-Site JSON Sync & AES-256-GCM Security** | Encrypts all API keys and webhook secrets at rest with AES-256-GCM. Export/import non-secret settings as JSON across multiple stores. |

---

## Installation (2 Minutes)

1. Make sure **WooCommerce** is installed and active (`WordPress 6.0+`, `PHP 7.4+`, `WooCommerce 7.0+`).
2. Download **[`zycom-order-guard.zip`](https://github.com/mrzico69/zycom-order-guard/releases/latest/download/zycom-order-guard.zip)**.
3. Go to **WordPress Admin -> Plugins -> Add New -> Upload Plugin**.
4. Select `zycom-order-guard.zip`, click **Install Now**, then **Activate Plugin**.
5. A new **ZYCOM Guard** menu will appear in your WordPress admin sidebar.

---

## Step-by-Step Setup Guide

### Step 1: General & Incomplete Checkout Recovery
1. Go to **ZYCOM Guard -> Settings & Sync**.
2. Enter your **Brand / Page Name** (used inside WhatsApp & SMS OTP messages).
3. Keep **Real-Time Checkout Lead Capture** turned **ON**.
4. Edit the **WhatsApp Follow-up Template** if desired. Supported placeholders:
   - `{name}` — Customer name
   - `{brand}` — Your Brand / Page name
   - `{items}` — Cart product names & quantities
   - `{total}` — Formatted order total

### Step 2: Connect BD Courier API & Smart DP% Filter
1. Get your Bearer API Token from [bdcourier.com](https://bdcourier.com).
2. Paste it into **BD Courier API Key (Bearer Token)**.
3. Configure your thresholds:
   - **Cache (Hours):** `12` *(reuses saved results for 12h to save API quota)*
   - **Min DP% Allowed:** `60` *(customers below 60% trigger the filter)*
   - **Min Parcels:** `2` *(first-time buyers with 0–1 parcels are not penalized)*
4. Pick **Action When Below DP%**:
   - **Require SMS OTP Verification** *(Recommended)* — displays an OTP popup at checkout so genuine low-DP customers can verify their phone.
   - **Block Checkout Immediately** — blocks the checkout with your custom Bengali/English message.

### Step 3: Enable Fraud Protection & SMS OTP Gateway
1. Toggle ON the protections you want:
   - **Enforce 11-Digit BD Phone (013–019)**
   - **Enable VPN / Proxy Blocker**
   - **Enable Repeat Order Blocker** (set **Cooldown Minutes** & **Max Active Orders**)
   - **Auto-Block High-Risk Users** (default risk threshold: `75`)
2. **VPN Detection Provider:**
   - `Built-in Headers (Free)` — zero API key required.
   - `ip-api.com (Free Tier)` — checks proxy/hosting IPs (cached 24h).
   - `proxycheck.io (Key)` — paste your API key for strict VPN detection.
3. **OTP SMS Gateway** *(required if using SMS OTP for low DP%)*:
   - **BulkSMSBD:** Select `BulkSMSBD`, enter your **Sender ID** and **SMS API Key**.
   - **GreenWeb BD:** Select `GreenWeb BD` and enter your **SMS API Key / Token**.
   - **Custom HTTP URL:** Enter any GET gateway URL using placeholders: `{phone}`, `{message}`, `{otp}`, `{api_key}`.
4. Click **Save All Settings**.

### Step 4: Connect Steadfast & Pathao Courier Dispatch
1. **Steadfast:** Toggle **Enable Steadfast Courier** ON, paste your **API Key** and **Secret Key**, and optionally set a **Webhook Bearer Secret**.
2. **Pathao:** Toggle **Enable Pathao Courier** ON (turn ON **Pathao Sandbox Mode** only for testing), and enter **Client ID**, **Client Secret**, **Username (Email)**, **Password**, and **Store ID**.
3. Click **Save All Settings**.

---

## How to Use Every Page & Tool

### 1. Incomplete Orders (`ZYCOM Guard -> Incomplete Orders`)
- **Live Capture:** As soon as a shopper types their name or phone on checkout (even if they close the tab), they appear in **Incomplete Orders** with their cart items, total, device, IP, and **DP%** badge.
- **Filter & Search:** Filter by `All`, `Incomplete`, `Contacted`, `Recovered`, `Converted`, or `Cancelled`, or search by name, phone, or address.
- **WhatsApp Recovery:** Click **WhatsApp** on any row to open `wa.me` with your pre-filled Bengali message and cart summary, then change the row status to `Contacted`.
- **1-Click Convert:** Once the customer confirms on call/WhatsApp, click **Convert** to automatically create a real WooCommerce `Processing` order with their items, shipping, and address.
- **Export CSV:** Click **Export CSV** to download up to 5,000 leads safely.

### 2. Phone Lookup (`ZYCOM Guard -> Phone Lookup`)
- Enter any Bangladeshi mobile number (`017XXXXXXXX`, `+88017...`, or Bengali digits) and click **Check History**.
- View:
  - Overall **BD Courier DP%** progress bar (`Green >= 75%`, `Amber 50–74%`, `Red < 50%`).
  - Per-courier breakdown (Pathao, Steadfast, RedX, etc.).
  - Your own store's **Local Store History** (total orders, completed, cancelled, direct order links).
- Check **Force live API refresh** if you want to bypass the 12-hour cache.

### 3. Fraud & Blocklist (`ZYCOM Guard -> Fraud & Blocklist`)
- **Manual Block:** Choose `Phone Number` or `IP Address`, enter the value + optional reason, and click **Add to Blocklist**.
- **Unblock:** Click **Unblock** next to any manual or auto-blocked entry.
- **Recent Guard Logs:** See every blocked or OTP-challenged attempt, which rule triggered (`vpn_proxy`, `repeat_order`, `low_dp_block`, `low_dp_otp`, `blocklist`), risk score, and timestamp.

### 4. Orders List & Order Edit Dispatch (`WooCommerce -> Orders`)
- **Orders List Column:** Look at the **ZYCOM DP% & History** column. Click **Check DP%** on any order without a cached score to fetch it inline.
- **Single Dispatch:** Open any WooCommerce Order and look at the **ZYCOM Courier DP%, Phone History & Dispatch** box in the right sidebar -> click **Send to Steadfast** or **Send to Pathao**.
- **Bulk Dispatch:** Select multiple orders in **WooCommerce -> Orders** -> **Bulk Actions** -> choose **ZYCOM: Send to Steadfast** or **ZYCOM: Send to Pathao** -> click **Apply**.

---

## Webhook Setup (Auto-Complete & Auto-Cancel)

Copy the webhook URLs shown inside **ZYCOM Guard -> Settings & Sync (Card 4)**:

- **Steadfast Webhook URL:** `https://yoursite.com/wp-json/zycom/v1/webhook/steadfast`
  - **Required:** Set a **Steadfast Webhook Bearer Secret** in ZYCOM settings and configure the same Bearer token in your Steadfast portal (webhooks without a configured secret are rejected with `401` for security).
  - When Steadfast sends `delivered` -> order becomes `Completed`. When `cancelled` -> order becomes `Cancelled`.
- **Pathao Webhook URL:** `https://yoursite.com/wp-json/zycom/v1/webhook/pathao`
  - **Required:** Set a **Pathao Webhook Signature Secret** in ZYCOM settings (matched against `X-Pathao-Signature`; webhooks without a configured secret are rejected with `401`).
  - Delivered parcels auto-complete the order; cancelled/returned parcels auto-cancel it.

---

## Multi-Site Settings Sync

Managing multiple WordPress/WooCommerce stores?
1. On your configured store, go to **ZYCOM Guard -> Settings & Sync** and click **Export Settings JSON** at the bottom.
2. On your next store, go to **Settings & Sync**, upload that `.json` file, and click **Import JSON**.
3. *(For security, API keys and secrets are excluded from JSON exports — enter your keys on each store once, where they are encrypted with AES-256-GCM.)*

---

## Troubleshooting & FAQ

- **Why does an order show a "Check DP%" button instead of a badge?**
  To keep your WooCommerce Orders list fast and save BD Courier API credits, only already-cached phones show the badge automatically. Click **Check DP%** once to fetch and cache it.
- **Does it work with WooCommerce HPOS & Block Checkout?**
  Yes! Both High-Performance Order Storage (`custom_order_tables`) and Checkout Blocks (`cart_checkout_blocks`) are supported natively.
- **Why isn't SMS OTP sending?**
  Make sure you selected an SMS Provider (`BulkSMSBD`, `GreenWeb BD`, or `Custom HTTP URL`), entered a valid API key/URL, and clicked **Save All Settings**.
- **Does the plugin slow down checkout?**
  No. Lead capture uses debounced non-blocking requests (`700ms` + `sendBeacon` on page exit), and BD Courier / VPN lookups are cached in your database/transients.

---

## Security & Privacy

- **Encrypted Secrets:** API keys and webhook secrets are encrypted in `wp_options` using `AES-256-GCM` keyed from your WordPress salts (`ZYCOM_Crypto`).
- **Safe CSV Export:** Sanitizes formula-injection prefixes (`=`, `+`, `-`, `@`) on all exported cells.
- **Clean Uninstall:** Drops custom tables (`wp_zycom_incomplete_orders`, `wp_zycom_blocklist`, `wp_zycom_fraud_logs`, `wp_zycom_courier_cache`) and settings when `delete_data_on_uninstall` is enabled.
- **Lightweight Usage Check:** Sends only the site URL, site title, plugin/WP/WC/PHP versions, and active/inactive status on activation, deactivation, and daily heartbeat — zero customer, order, or API key data is ever transmitted.

---

## Author

Built by **Zico (ZYCOM)** — [@mrzico69](https://github.com/mrzico69)

Licensed under **GPLv2 or later**. See [LICENSE](LICENSE) for details.
