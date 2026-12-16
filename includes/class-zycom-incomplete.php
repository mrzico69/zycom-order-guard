<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZYCOM_Incomplete {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_assets' ] );
        add_action( 'wp_ajax_zycom_capture_incomplete', [ $this, 'ajax_capture' ] );
        add_action( 'wp_ajax_nopriv_zycom_capture_incomplete', [ $this, 'ajax_capture' ] );

        // Auto-mark lead as recovered when a real order is placed (Classic + Block Checkout).
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'mark_lead_recovered' ], 10, 3 );
        add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'mark_lead_recovered_order' ], 10, 1 );

        // Admin AJAX actions.
        add_action( 'wp_ajax_zycom_io_convert_order', [ $this, 'ajax_convert_to_order' ] );
        add_action( 'wp_ajax_zycom_io_update_status', [ $this, 'ajax_update_status' ] );
        add_action( 'wp_ajax_zycom_io_delete_lead', [ $this, 'ajax_delete_lead' ] );
        add_action( 'admin_post_zycom_io_export_csv', [ $this, 'handle_export_csv' ] );
    }

    public function enqueue_checkout_assets() {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
            return;
        }
        $css = ZYCOM_OG_PATH . 'assets/css/checkout.css';
        $js  = ZYCOM_OG_PATH . 'assets/js/checkout-guard.js';

        wp_enqueue_style(
            'zycom-og-checkout',
            ZYCOM_OG_URL . 'assets/css/checkout.css',
            [],
            file_exists( $css ) ? (string) filemtime( $css ) : ZYCOM_OG_VERSION
        );
        wp_enqueue_script(
            'zycom-og-checkout-guard',
            ZYCOM_OG_URL . 'assets/js/checkout-guard.js',
            [],
            file_exists( $js ) ? (string) filemtime( $js ) : ZYCOM_OG_VERSION,
            true
        );

        wp_localize_script( 'zycom-og-checkout-guard', 'zycomOgCheckoutCfg', [
            'ajax_url'           => admin_url( 'admin-ajax.php' ),
            'capture_nonce'      => wp_create_nonce( 'zycom_capture_nonce' ),
            'otp_nonce'          => wp_create_nonce( 'zycom_otp_nonce' ),
            'incomplete_enabled' => (bool) ZYCOM_Helpers::get_setting( 'incomplete_enabled', 1 ),
        ] );
    }

    private function get_cart_snapshot() {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
            return [ [], 0.00, 0.00, 0.00 ];
        }
        $items    = [];
        $subtotal = 0.00;
        foreach ( WC()->cart->get_cart() as $cart_item ) {
            $product = $cart_item['data'] ?? null;
            if ( ! $product || ! $product->exists() || empty( $cart_item['quantity'] ) ) {
                continue;
            }
            $qty        = (int) $cart_item['quantity'];
            $unit_price = (float) $product->get_price();
            $line_total = round( $unit_price * $qty, 2 );
            $subtotal  += $line_total;
            $pid        = (int) ( $cart_item['product_id'] ?? $product->get_id() );
            $vid        = (int) ( $cart_item['variation_id'] ?? 0 );
            $thumb      = get_the_post_thumbnail_url( $pid, 'thumbnail' );
            if ( ! $thumb && function_exists( 'wc_placeholder_img_src' ) ) {
                $thumb = wc_placeholder_img_src( 'thumbnail' );
            }
            $items[] = [
                'product_id'   => $pid,
                'variation_id' => $vid,
                'name'         => wp_strip_all_tags( $product->get_name() ),
                'qty'          => $qty,
                'unit_price'   => $unit_price,
                'line_total'   => $line_total,
                'thumb'        => esc_url_raw( (string) $thumb ),
            ];
        }

        $shipping = (float) WC()->cart->get_shipping_total();
        $total    = (float) WC()->cart->get_total( 'edit' );
        if ( $total <= 0 ) {
            $total = round( $subtotal + $shipping, 2 );
        }

        return [ $items, round( $subtotal, 2 ), round( $shipping, 2 ), round( $total, 2 ) ];
    }

    public function ajax_capture() {
        if ( ! ZYCOM_Helpers::get_setting( 'incomplete_enabled', 1 ) ) {
            wp_send_json_success( [ 'skipped' => true ] );
        }
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'zycom_capture_nonce' ) ) {
            wp_send_json_error( [ 'message' => 'invalid_nonce' ], 403 );
        }

        $token = isset( $_POST['session_token'] ) ? preg_replace( '/[^a-zA-Z0-9_-]/', '', wp_unslash( $_POST['session_token'] ) ) : '';
        if ( strlen( $token ) < 8 ) {
            wp_send_json_error( [ 'message' => 'invalid_token' ], 400 );
        }

        $name         = isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '';
        $phone_raw    = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
        $phone        = ZYCOM_Helpers::normalize_phone( $phone_raw );
        if ( $phone === '' && $phone_raw !== '' ) {
            $phone = mb_substr( $phone_raw, 0, 32 );
        }
        $email        = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $address      = isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '';
        $city         = isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
        $state_code   = isset( $_POST['state_code'] ) ? sanitize_text_field( wp_unslash( $_POST['state_code'] ) ) : '';
        $order_note   = isset( $_POST['order_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['order_note'] ) ) : '';
        $checkout_url = isset( $_POST['checkout_url'] ) ? esc_url_raw( wp_unslash( $_POST['checkout_url'] ) ) : '';

        if ( mb_strlen( $name ) < 2 && strlen( $phone ) < 3 && mb_strlen( $address ) < 3 ) {
            wp_send_json_success( [ 'skipped' => true ] );
        }

        [ $cart_items, $subtotal, $shipping_cost, $est_total ] = $this->get_cart_snapshot();
        if ( empty( $cart_items ) ) {
            wp_send_json_success( [ 'skipped' => true, 'reason' => 'empty_cart' ] );
        }

        $state_label = $state_code;
        if ( function_exists( 'WC' ) && WC()->countries ) {
            $country = WC()->customer ? WC()->customer->get_billing_country() : WC()->countries->get_base_country();
            $states  = WC()->countries->get_states( $country );
            if ( is_array( $states ) && isset( $states[ $state_code ] ) ) {
                $state_label = $states[ $state_code ];
            }
        }

        // Attach cached BD Courier DP% if phone is valid.
        $dp_ratio        = null;
        $courier_summary = null;
        if ( ZYCOM_Helpers::is_valid_bd_phone( $phone ) && ZYCOM_Helpers::get_setting( 'bdcourier_api_key' ) !== '' ) {
            $res = ZYCOM_BD_Courier::instance()->check_phone( $phone, false );
            if ( is_array( $res ) ) {
                $dp_ratio        = (float) $res['dp_ratio'];
                $courier_summary = wp_json_encode( [
                    'dp_ratio'       => $res['dp_ratio'],
                    'total_parcel'   => $res['total_parcel'],
                    'success_parcel' => $res['success_parcel'],
                ] );
            }
        }

        $ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        $device = preg_match( '/Mobile|Android|iPhone|iPad/i', $ua ) ? 'Mobile' : 'Desktop';
        $ip     = ZYCOM_Helpers::get_client_ip();
        $now    = current_time( 'mysql' );

        global $wpdb;
        $table = ZYCOM_DB::table_incomplete();

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, tracking_data FROM {$table} WHERE session_token = %s AND status = 'incomplete' ORDER BY id DESC LIMIT 1",
                $token
            )
        );

        $tracking = [];
        if ( $existing && ! empty( $existing->tracking_data ) ) {
            $dec = json_decode( (string) $existing->tracking_data, true );
            if ( is_array( $dec ) ) {
                $tracking = $dec;
            }
        }
        foreach ( [ 'fbp' => '_fbp', 'fbc' => '_fbc', 'utm_source' => 'utm_source', 'utm_campaign' => 'utm_campaign' ] as $tk => $ck ) {
            if ( ! empty( $_COOKIE[ $ck ] ) ) {
                $tracking[ $tk ] = mb_substr( sanitize_text_field( wp_unslash( $_COOKIE[ $ck ] ) ), 0, 255 );
            }
        }

        $data = [
            'session_token'   => substr( $token, 0, 64 ),
            'customer_name'   => mb_substr( $name, 0, 191 ),
            'phone'           => substr( $phone, 0, 32 ),
            'email'           => mb_substr( $email, 0, 191 ),
            'address'         => $address,
            'city'            => mb_substr( $city, 0, 120 ),
            'state_code'      => substr( $state_code, 0, 64 ),
            'state_label'     => mb_substr( $state_label, 0, 120 ),
            'order_note'      => $order_note,
            'cart_items'      => wp_json_encode( $cart_items, JSON_UNESCAPED_UNICODE ),
            'subtotal'        => $subtotal,
            'shipping_cost'   => $shipping_cost,
            'estimated_total' => $est_total,
            'dp_ratio'        => $dp_ratio,
            'courier_summary' => $courier_summary,
            'ip_address'      => $ip,
            'user_agent'      => mb_substr( $ua, 0, 255 ),
            'device_type'     => $device,
            'checkout_url'    => mb_substr( $checkout_url, 0, 255 ),
            'tracking_data'   => ! empty( $tracking ) ? wp_json_encode( $tracking, JSON_UNESCAPED_UNICODE ) : null,
            'updated_at'      => $now,
        ];

        if ( $existing ) {
            $wpdb->update( $table, $data, [ 'id' => (int) $existing->id ] );
            $lead_id = (int) $existing->id;
        } else {
            $data['status']     = 'incomplete';
            $data['created_at'] = $now;
            $wpdb->insert( $table, $data );
            $lead_id = (int) $wpdb->insert_id;
        }

        wp_send_json_success( [ 'lead_id' => $lead_id ] );
    }

    public function mark_lead_recovered( $order_id, $posted_data = [], $order = null ) {
        if ( ! $order ) {
            $order = wc_get_order( $order_id );
        }
        $this->mark_lead_recovered_order( $order );
    }

    public function mark_lead_recovered_order( $order ) {
        if ( ! $order instanceof WC_Order ) {
            return;
        }
        global $wpdb;
        $table = ZYCOM_DB::table_incomplete();
        $token = isset( $_COOKIE['zycom_io_token'] ) ? preg_replace( '/[^a-zA-Z0-9_-]/', '', wp_unslash( $_COOKIE['zycom_io_token'] ) ) : '';
        $phone = ZYCOM_Helpers::normalize_phone( $order->get_billing_phone() );
        $now   = current_time( 'mysql' );

        if ( strlen( $token ) >= 8 ) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET status = 'recovered', converted_order_id = %d, updated_at = %s WHERE session_token = %s AND status = 'incomplete'",
                    $order->get_id(),
                    $now,
                    $token
                )
            );
        }
        if ( strlen( $phone ) >= 7 ) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET status = 'recovered', converted_order_id = %d, updated_at = %s WHERE phone = %s AND status = 'incomplete' AND updated_at >= DATE_SUB(%s, INTERVAL 24 HOUR)",
                    $order->get_id(),
                    $now,
                    $phone,
                    $now
                )
            );
        }
    }

    public function ajax_convert_to_order() {
        check_ajax_referer( 'zycom_og_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }
        $lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        if ( ! $lead_id ) {
            wp_send_json_error( [ 'message' => 'Invalid lead ID' ], 400 );
        }

        global $wpdb;
        $table = ZYCOM_DB::table_incomplete();
        $lead  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $lead_id ), ARRAY_A );
        if ( ! $lead ) {
            wp_send_json_error( [ 'message' => 'Lead not found' ], 404 );
        }
        if ( ! empty( $lead['converted_order_id'] ) ) {
            $existing_order = wc_get_order( (int) $lead['converted_order_id'] );
            if ( $existing_order ) {
                wp_send_json_success( [
                    'order_id' => $existing_order->get_id(),
                    'edit_url' => $existing_order->get_edit_order_url(),
                ] );
            }
        }

        $items = json_decode( (string) $lead['cart_items'], true );
        if ( ! is_array( $items ) || empty( $items ) ) {
            wp_send_json_error( [ 'message' => 'Lead has no cart items.' ], 400 );
        }

        $order = wc_create_order( [ 'status' => 'processing' ] );
        foreach ( $items as $item ) {
            $pid     = (int) ( $item['variation_id'] ?: $item['product_id'] );
            $product = wc_get_product( $pid );
            if ( $product ) {
                $order->add_product( $product, max( 1, (int) $item['qty'] ) );
            }
        }

        $country = WC()->countries ? WC()->countries->get_base_country() : 'BD';
        $address = [
            'first_name' => $lead['customer_name'],
            'phone'      => $lead['phone'],
            'email'      => $lead['email'],
            'address_1'  => $lead['address'],
            'city'       => $lead['city'],
            'state'      => $lead['state_code'],
            'country'    => $country,
        ];
        $order->set_address( $address, 'billing' );
        $order->set_address( $address, 'shipping' );

        if ( (float) $lead['shipping_cost'] > 0 ) {
            $ship_item = new WC_Order_Item_Shipping();
            $ship_item->set_method_title( __( 'Shipping', 'zycom-order-guard' ) );
            $ship_item->set_total( (float) $lead['shipping_cost'] );
            $order->add_item( $ship_item );
        }

        if ( ! empty( $lead['order_note'] ) ) {
            $order->set_customer_note( $lead['order_note'] );
        }

        $order->add_order_note( sprintf( 'Converted from ZYCOM Incomplete Order Lead #%d.', $lead_id ) );
        $order->calculate_totals();
        $order->save();

        $wpdb->update(
            $table,
            [
                'status'             => 'converted',
                'converted_order_id' => $order->get_id(),
                'updated_at'         => current_time( 'mysql' ),
            ],
            [ 'id' => $lead_id ]
        );

        wp_send_json_success( [
            'order_id' => $order->get_id(),
            'edit_url' => $order->get_edit_order_url(),
        ] );
    }

    public function ajax_update_status() {
        check_ajax_referer( 'zycom_og_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }
        $lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        $status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        $allowed = [ 'incomplete', 'contacted', 'recovered', 'converted', 'cancelled' ];
        if ( ! $lead_id || ! in_array( $status, $allowed, true ) ) {
            wp_send_json_error( [ 'message' => 'Invalid input' ], 400 );
        }
        global $wpdb;
        $wpdb->update(
            ZYCOM_DB::table_incomplete(),
            [ 'status' => $status, 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $lead_id ]
        );
        wp_send_json_success();
    }

    public function ajax_delete_lead() {
        check_ajax_referer( 'zycom_og_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }
        $lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        if ( ! $lead_id ) {
            wp_send_json_error( [ 'message' => 'Invalid ID' ], 400 );
        }
        global $wpdb;
        $wpdb->delete( ZYCOM_DB::table_incomplete(), [ 'id' => $lead_id ], [ '%d' ] );
        wp_send_json_success();
    }

    public function handle_export_csv() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized', 403 );
        }
        check_admin_referer( 'zycom_io_export_csv' );

        global $wpdb;
        $table = ZYCOM_DB::table_incomplete();
        $rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 5000", ARRAY_A );

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="zycom-incomplete-orders-' . gmdate( 'Y-m-d' ) . '.csv"' );

        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, [ 'ID', 'Name', 'Phone', 'Email', 'Address', 'Total', 'DP%', 'Status', 'IP', 'Device', 'Updated At' ] );
        foreach ( $rows as $r ) {
            fputcsv( $out, [
                $r['id'],
                ZYCOM_Helpers::sanitize_csv_cell( $r['customer_name'] ),
                ZYCOM_Helpers::sanitize_csv_cell( $r['phone'] ),
                ZYCOM_Helpers::sanitize_csv_cell( $r['email'] ),
                ZYCOM_Helpers::sanitize_csv_cell( $r['address'] ),
                $r['estimated_total'],
                $r['dp_ratio'] !== null ? $r['dp_ratio'] . '%' : 'N/A',
                $r['status'],
                $r['ip_address'],
                $r['device_type'],
                $r['updated_at'],
            ] );
        }
        fclose( $out );
        exit;
    }
}
