<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZYCOM_DB {

    const DB_VERSION_OPTION = 'zycom_og_db_version';

    public static function table_incomplete() {
        global $wpdb;
        return $wpdb->prefix . 'zycom_incomplete_orders';
    }

    public static function table_blocklist() {
        global $wpdb;
        return $wpdb->prefix . 'zycom_blocklist';
    }

    public static function table_fraud_logs() {
        global $wpdb;
        return $wpdb->prefix . 'zycom_fraud_logs';
    }

    public static function table_courier_cache() {
        global $wpdb;
        return $wpdb->prefix . 'zycom_courier_cache';
    }

    public static function activate() {
        self::create_tables();
        update_option( self::DB_VERSION_OPTION, ZYCOM_OG_VERSION );
    }

    public static function maybe_upgrade() {
        if ( get_option( self::DB_VERSION_OPTION ) !== ZYCOM_OG_VERSION ) {
            self::create_tables();
            update_option( self::DB_VERSION_OPTION, ZYCOM_OG_VERSION );
        }
    }

    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $t_inc = self::table_incomplete();
        $sql_inc = "CREATE TABLE {$t_inc} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_token VARCHAR(64) NOT NULL,
            customer_name VARCHAR(191) NOT NULL DEFAULT '',
            phone VARCHAR(32) NOT NULL DEFAULT '',
            email VARCHAR(191) NOT NULL DEFAULT '',
            address TEXT NULL,
            city VARCHAR(120) NOT NULL DEFAULT '',
            state_code VARCHAR(64) NOT NULL DEFAULT '',
            state_label VARCHAR(120) NOT NULL DEFAULT '',
            order_note TEXT NULL,
            cart_items LONGTEXT NULL,
            subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            shipping_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            estimated_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            dp_ratio DECIMAL(5,2) NULL DEFAULT NULL,
            courier_summary LONGTEXT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'incomplete',
            converted_order_id BIGINT UNSIGNED NULL,
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            device_type VARCHAR(20) NOT NULL DEFAULT 'Desktop',
            checkout_url VARCHAR(255) NOT NULL DEFAULT '',
            tracking_data LONGTEXT NULL,
            admin_note TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_session_token (session_token),
            KEY idx_phone (phone),
            KEY idx_status (status),
            KEY idx_updated_at (updated_at)
        ) {$charset};";
        dbDelta( $sql_inc );

        $t_blk = self::table_blocklist();
        $sql_blk = "CREATE TABLE {$t_blk} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            block_type VARCHAR(16) NOT NULL DEFAULT 'phone',
            block_value VARCHAR(100) NOT NULL,
            reason VARCHAR(255) NOT NULL DEFAULT '',
            source VARCHAR(32) NOT NULL DEFAULT 'manual',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            expires_at DATETIME NULL DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_type_value (block_type, block_value),
            KEY idx_active (is_active)
        ) {$charset};";
        dbDelta( $sql_blk );

        $t_log = self::table_fraud_logs();
        $sql_log = "CREATE TABLE {$t_log} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            phone VARCHAR(32) NOT NULL DEFAULT '',
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            rule_triggered VARCHAR(64) NOT NULL DEFAULT '',
            action_taken VARCHAR(24) NOT NULL DEFAULT 'blocked',
            risk_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            dp_ratio DECIMAL(5,2) NULL DEFAULT NULL,
            is_vpn TINYINT(1) NOT NULL DEFAULT 0,
            details TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_phone (phone),
            KEY idx_ip (ip_address),
            KEY idx_created_at (created_at)
        ) {$charset};";
        dbDelta( $sql_log );

        $t_cache = self::table_courier_cache();
        $sql_cache = "CREATE TABLE {$t_cache} (
            phone VARCHAR(32) NOT NULL,
            dp_ratio DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            total_parcel INT UNSIGNED NOT NULL DEFAULT 0,
            success_parcel INT UNSIGNED NOT NULL DEFAULT 0,
            cancelled_parcel INT UNSIGNED NOT NULL DEFAULT 0,
            raw_json LONGTEXT NULL,
            fetched_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            PRIMARY KEY  (phone),
            KEY idx_expires (expires_at)
        ) {$charset};";
        dbDelta( $sql_cache );
    }
}
