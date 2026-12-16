<?php
/**
 * Plugin Name: ZYCOM Order Guard & Courier Suite
 * Plugin URI:  https://zycom.com.bd
 * Description: Universal WooCommerce Order Protection, Incomplete Checkout Recovery, BD Courier DP% Smart Filter (Block/OTP), VPN/Proxy Blocker, Repeat Order Blocker, Fraud Auto-Block, and Pathao/Steadfast Courier Entry & Webhooks. 100% Free & Clean.
 * Version:     1.0.2
 * Author:      ZYCOM
 * License:     GPLv2 or later
 * Text Domain: zycom-order-guard
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 9.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ZYCOM_OG_VERSION', '1.0.2' );
define( 'ZYCOM_OG_FILE', __FILE__ );
define( 'ZYCOM_OG_PATH', plugin_dir_path( __FILE__ ) );
define( 'ZYCOM_OG_URL', plugin_dir_url( __FILE__ ) );

// Declare WooCommerce HPOS & Cart/Checkout Blocks compatibility.
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

// Load core classes.
require_once ZYCOM_OG_PATH . 'includes/class-zycom-crypto.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-helpers.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-db.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-bdcourier.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-incomplete.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-fraud-guard.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-courier.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-admin.php';
require_once ZYCOM_OG_PATH . 'includes/class-zycom-telemetry.php';

register_activation_hook( __FILE__, function () {
    ZYCOM_DB::activate();
    ZYCOM_Telemetry::on_activate();
} );
register_deactivation_hook( __FILE__, [ 'ZYCOM_Telemetry', 'on_deactivate' ] );

add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'activate_plugins' ) ) {
                return;
            }
            echo '<div class="notice notice-warning"><p><strong>ZYCOM Order Guard &amp; Courier Suite</strong> requires WooCommerce to be installed and active.</p></div>';
        } );
        return;
    }

    ZYCOM_DB::maybe_upgrade();
    ZYCOM_BD_Courier::instance();
    ZYCOM_Incomplete::instance();
    ZYCOM_Fraud_Guard::instance();
    ZYCOM_Courier::instance();
    ZYCOM_Telemetry::instance();
    if ( is_admin() ) {
        ZYCOM_Admin::instance();
    }
}, 15 );
