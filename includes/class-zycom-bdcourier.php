<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZYCOM_BD_Courier {

    private static $instance = null;
    const API_URL = 'https://api.bdcourier.com/courier-check';

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Orders list column (Legacy CPT + HPOS).
        add_filter( 'manage_edit-shop_order_columns', [ $this, 'add_order_column' ], 25 );
        add_action( 'manage_shop_order_posts_custom_column', [ $this, 'render_order_column_legacy' ], 25, 2 );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', [ $this, 'add_order_column' ], 25 );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', [ $this, 'render_order_column_hpos' ], 25, 2 );

        // Order edit metabox (Legacy + HPOS).
        add_action( 'add_meta_boxes', [ $this, 'add_order_metabox' ] );

        // Admin AJAX lookup.
        add_action( 'wp_ajax_zycom_og_courier_lookup', [ $this, 'ajax_lookup' ] );
    }

    /**
     * Query BD Courier API (with DB cache) and return normalized summary.
     */
    public function check_phone( $raw_phone, $force_refresh = false ) {
        $phone = ZYCOM_Helpers::normalize_phone( $raw_phone );
        if ( strlen( $phone ) < 10 ) {
            return new WP_Error( 'invalid_phone', __( 'Invalid phone number.', 'zycom-order-guard' ) );
        }

        global $wpdb;
        $table = ZYCOM_DB::table_courier_cache();
        $now   = current_time( 'mysql' );

        if ( ! $force_refresh ) {
            $cached = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM {$table} WHERE phone = %s AND expires_at > %s LIMIT 1",
                    $phone,
                    $now
                ),
                ARRAY_A
            );
            if ( $cached && ! empty( $cached['raw_json'] ) ) {
                $decoded = json_decode( $cached['raw_json'], true );
                if ( is_array( $decoded ) ) {
                    $decoded['cached']     = true;
                    $decoded['fetched_at'] = $cached['fetched_at'];
                    return $decoded;
                }
            }
        }

        $api_key = ZYCOM_Helpers::get_setting( 'bdcourier_api_key' );
        if ( empty( $api_key ) ) {
            return new WP_Error( 'missing_api_key', __( 'BD Courier API key is not configured.', 'zycom-order-guard' ) );
        }

        $response = wp_remote_post(
            self::API_URL,
            [
                'timeout' => 12,
                'headers' => [
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $api_key,
                    'Accept'        => 'application/json',
                ],
                'body'    => wp_json_encode( [ 'phone' => $phone ] ),
            ]
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $json = json_decode( $body, true );

        if ( $code < 200 || $code >= 300 || ! is_array( $json ) ) {
            $msg = is_array( $json ) && ! empty( $json['message'] ) ? $json['message'] : 'HTTP ' . $code;
            return new WP_Error( 'api_error', $msg );
        }

        $parsed = $this->parse_api_response( $phone, $json );

        $ttl_hours = max( 1, (int) ZYCOM_Helpers::get_setting( 'bdcourier_cache_hours', 12 ) );
        $expires   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + ( $ttl_hours * HOUR_IN_SECONDS ) );

        $wpdb->replace(
            $table,
            [
                'phone'            => $phone,
                'dp_ratio'         => $parsed['dp_ratio'],
                'total_parcel'     => $parsed['total_parcel'],
                'success_parcel'   => $parsed['success_parcel'],
                'cancelled_parcel' => $parsed['cancelled_parcel'],
                'raw_json'         => wp_json_encode( $parsed, JSON_UNESCAPED_UNICODE ),
                'fetched_at'       => $now,
                'expires_at'       => $expires,
            ],
            [ '%s', '%f', '%d', '%d', '%d', '%s', '%s', '%s' ]
        );

        $parsed['cached']     = false;
        $parsed['fetched_at'] = $now;
        return $parsed;
    }

    private function parse_api_response( $phone, array $json ) {
        $couriers         = [];
        $total_parcel     = 0;
        $success_parcel   = 0;
        $cancelled_parcel = 0;

        $data = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : [];
        if ( isset( $data['courierData'] ) && is_array( $data['courierData'] ) ) {
            $data = $data['courierData'];
        }

        foreach ( $data as $key => $item ) {
            if ( ! is_array( $item ) || $key === 'summary' ) {
                continue;
            }
            if ( ! isset( $item['total_parcel'] ) && ! isset( $item['success_parcel'] ) ) {
                continue;
            }
            $t = (int) ( $item['total_parcel'] ?? 0 );
            $s = (int) ( $item['success_parcel'] ?? 0 );
            $c = (int) ( $item['cancelled_parcel'] ?? max( 0, $t - $s ) );
            $r = isset( $item['success_ratio'] ) ? (float) $item['success_ratio'] : ( $t > 0 ? round( ( $s / $t ) * 100, 2 ) : 0.0 );

            $total_parcel     += $t;
            $success_parcel   += $s;
            $cancelled_parcel += $c;

            $couriers[ sanitize_key( (string) $key ) ] = [
                'name'             => sanitize_text_field( (string) ( $item['name'] ?? ucfirst( (string) $key ) ) ),
                'logo'             => esc_url_raw( (string) ( $item['logo'] ?? '' ) ),
                'total_parcel'     => $t,
                'success_parcel'   => $s,
                'cancelled_parcel' => $c,
                'success_ratio'    => $r,
            ];
        }

        if ( isset( $data['summary'] ) && is_array( $data['summary'] ) ) {
            $sum = $data['summary'];
            if ( isset( $sum['total_parcel'] ) ) {
                $total_parcel = (int) $sum['total_parcel'];
            }
            if ( isset( $sum['success_parcel'] ) ) {
                $success_parcel = (int) $sum['success_parcel'];
            }
            if ( isset( $sum['cancelled_parcel'] ) ) {
                $cancelled_parcel = (int) $sum['cancelled_parcel'];
            }
        }

        $dp_ratio = $total_parcel > 0 ? round( ( $success_parcel / $total_parcel ) * 100, 2 ) : 0.0;

        return [
            'phone'            => $phone,
            'total_parcel'     => $total_parcel,
            'success_parcel'   => $success_parcel,
            'cancelled_parcel' => $cancelled_parcel,
            'dp_ratio'         => $dp_ratio,
            'couriers'         => $couriers,
        ];
    }

    /**
     * Local WooCommerce Phone History (HPOS + Legacy compatible).
     */
    public function get_local_phone_history( $raw_phone, $exclude_order_id = 0 ) {
        $norm = ZYCOM_Helpers::normalize_phone( $raw_phone );
        if ( strlen( $norm ) < 7 ) {
            return [
                'total_orders' => 0,
                'completed'    => 0,
                'cancelled'    => 0,
                'processing'   => 0,
                'total_spent'  => 0.0,
                'orders'       => [],
            ];
        }

        $variants = array_unique( array_filter( [
            $norm,
            '+88' . $norm,
            '88' . $norm,
            substr( $norm, 1 ),
        ] ) );

        $args = [
            'limit'        => 30,
            'orderby'      => 'date',
            'order'        => 'DESC',
            'billing_phone' => $variants[0],
        ];

        // Query across common variants using meta_query fallback if needed.
        $orders = wc_get_orders( [
            'limit'      => 40,
            'orderby'    => 'date',
            'order'      => 'DESC',
            'meta_query' => [
                [
                    'key'     => '_billing_phone',
                    'value'   => $variants,
                    'compare' => 'IN',
                ],
            ],
        ] );

        $summary = [
            'total_orders' => 0,
            'completed'    => 0,
            'cancelled'    => 0,
            'processing'   => 0,
            'total_spent'  => 0.0,
            'orders'       => [],
        ];

        foreach ( $orders as $order ) {
            if ( ! $order instanceof WC_Order ) {
                continue;
            }
            if ( $exclude_order_id && $order->get_id() === (int) $exclude_order_id ) {
                continue;
            }
            $status = $order->get_status();
            $summary['total_orders']++;
            if ( in_array( $status, [ 'completed' ], true ) ) {
                $summary['completed']++;
                $summary['total_spent'] += (float) $order->get_total();
            } elseif ( in_array( $status, [ 'cancelled', 'failed', 'refunded' ], true ) ) {
                $summary['cancelled']++;
            } else {
                $summary['processing']++;
                $summary['total_spent'] += (float) $order->get_total();
            }

            if ( count( $summary['orders'] ) < 10 ) {
                $summary['orders'][] = [
                    'id'       => $order->get_id(),
                    'number'   => $order->get_order_number(),
                    'status'   => wc_get_order_status_name( $status ),
                    'total'    => (float) $order->get_total(),
                    'date'     => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d H:i' ) : '',
                    'edit_url' => $order->get_edit_order_url(),
                ];
            }
        }

        return $summary;
    }

    public function add_order_column( $columns ) {
        $new = [];
        foreach ( $columns as $k => $v ) {
            $new[ $k ] = $v;
            if ( $k === 'order_status' ) {
                $new['zycom_dp_history'] = __( 'ZYCOM DP% & History', 'zycom-order-guard' );
            }
        }
        if ( ! isset( $new['zycom_dp_history'] ) ) {
            $new['zycom_dp_history'] = __( 'ZYCOM DP% & History', 'zycom-order-guard' );
        }
        return $new;
    }

    public function render_order_column_legacy( $column, $post_id ) {
        if ( $column !== 'zycom_dp_history' ) {
            return;
        }
        $order = wc_get_order( $post_id );
        if ( $order ) {
            $this->render_order_column_content( $order );
        }
    }

    public function render_order_column_hpos( $column, $order ) {
        if ( $column !== 'zycom_dp_history' || ! $order instanceof WC_Order ) {
            return;
        }
        $this->render_order_column_content( $order );
    }

    private function render_order_column_content( WC_Order $order ) {
        $phone = ZYCOM_Helpers::normalize_phone( $order->get_billing_phone() );
        if ( ! $phone ) {
            echo '<span class="zy-badge zy-badge-muted">—</span>';
            return;
        }
        global $wpdb;
        $table  = ZYCOM_DB::table_courier_cache();
        $cached = $wpdb->get_row( $wpdb->prepare( "SELECT dp_ratio, total_parcel, success_parcel, cancelled_parcel FROM {$table} WHERE phone = %s LIMIT 1", $phone ), ARRAY_A );

        if ( $cached ) {
            $dp    = (float) $cached['dp_ratio'];
            $class = $dp >= 75 ? 'zy-badge-ok' : ( $dp >= 50 ? 'zy-badge-warn' : 'zy-badge-danger' );
            echo '<span class="zy-badge ' . esc_attr( $class ) . '">' . esc_html( $dp . '%' ) . '</span> ';
            echo '<small>(' . (int) $cached['success_parcel'] . '/' . (int) $cached['total_parcel'] . ')</small>';
        } else {
            echo '<button type="button" class="button button-small zy-btn-check-dp" data-phone="' . esc_attr( $phone ) . '">' . esc_html__( 'Check DP%', 'zycom-order-guard' ) . '</button>';
        }
    }

    public function add_order_metabox() {
        $screens = [ 'shop_order' ];
        if ( function_exists( 'wc_get_page_screen_id' ) ) {
            $screens[] = wc_get_page_screen_id( 'shop-order' );
        }
        foreach ( array_unique( $screens ) as $screen ) {
            add_meta_box(
                'zycom_og_order_guard_box',
                __( 'ZYCOM Courier DP%, Phone History & Dispatch', 'zycom-order-guard' ),
                [ $this, 'render_order_metabox' ],
                $screen,
                'side',
                'high'
            );
        }
    }

    public function render_order_metabox( $post_or_order ) {
        $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
        if ( ! $order ) {
            return;
        }
        $phone   = ZYCOM_Helpers::normalize_phone( $order->get_billing_phone() );
        $history = $this->get_local_phone_history( $phone, $order->get_id() );
        $courier = $phone ? $this->check_phone( $phone, false ) : null;

        echo '<div class="zy-metabox">';
        echo '<p><strong>' . esc_html__( 'Phone:', 'zycom-order-guard' ) . '</strong> ' . esc_html( $phone ?: 'N/A' ) . '</p>';

        if ( is_array( $courier ) ) {
            $dp    = (float) $courier['dp_ratio'];
            $class = $dp >= 75 ? 'zy-badge-ok' : ( $dp >= 50 ? 'zy-badge-warn' : 'zy-badge-danger' );
            echo '<p><strong>' . esc_html__( 'BD Courier DP%:', 'zycom-order-guard' ) . '</strong> <span class="zy-badge ' . esc_attr( $class ) . '">' . esc_html( $dp . '%' ) . '</span> (' . (int) $courier['success_parcel'] . '/' . (int) $courier['total_parcel'] . ')</p>';
            if ( ! empty( $courier['couriers'] ) ) {
                echo '<ul class="zy-mini-list">';
                foreach ( $courier['couriers'] as $c ) {
                    echo '<li>' . esc_html( $c['name'] ) . ': ' . (int) $c['success_parcel'] . '/' . (int) $c['total_parcel'] . ' (' . esc_html( $c['success_ratio'] ) . '%)</li>';
                }
                echo '</ul>';
            }
        } elseif ( is_wp_error( $courier ) ) {
            echo '<p class="description">' . esc_html( $courier->get_error_message() ) . '</p>';
        }

        echo '<hr><p><strong>' . esc_html__( 'Local Store History:', 'zycom-order-guard' ) . '</strong></p>';
        echo '<p>' . sprintf(
            esc_html__( 'Orders: %1$d | Completed: %2$d | Cancelled: %3$d', 'zycom-order-guard' ),
            (int) $history['total_orders'],
            (int) $history['completed'],
            (int) $history['cancelled']
        ) . '</p>';

        do_action( 'zycom_og_order_metabox_after', $order );
        echo '</div>';
    }

    public function ajax_lookup() {
        check_ajax_referer( 'zycom_og_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }
        $raw   = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
        $force = ! empty( $_POST['force'] );
        $res   = $this->check_phone( $raw, $force );
        $hist  = $this->get_local_phone_history( $raw );

        if ( is_wp_error( $res ) ) {
            wp_send_json_error( [
                'message' => $res->get_error_message(),
                'history' => $hist,
            ] );
        }
        wp_send_json_success( [
            'courier' => $res,
            'history' => $hist,
        ] );
    }
}
