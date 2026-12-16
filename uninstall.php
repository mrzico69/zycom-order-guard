<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$settings = get_option( 'zycom_og_settings', [] );
if ( ! empty( $settings['delete_data_on_uninstall'] ) ) {
    global $wpdb;
    $tables = [
        $wpdb->prefix . 'zycom_incomplete_orders',
        $wpdb->prefix . 'zycom_blocklist',
        $wpdb->prefix . 'zycom_fraud_logs',
        $wpdb->prefix . 'zycom_courier_cache',
    ];
    foreach ( $tables as $t ) {
        $wpdb->query( "DROP TABLE IF EXISTS {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }
    delete_option( 'zycom_og_settings' );
    delete_option( 'zycom_og_db_version' );
}
