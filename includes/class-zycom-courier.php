<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZYCOM_Courier {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Add Dispatch buttons inside ZYCOM Order Metabox.
        add_action( 'zycom_og_order_metabox_after', [ $this, 'render_metabox_dispatch' ] );

        // Admin AJAX send parcel.
        add_action( 'wp_ajax_zycom_send_courier', [ $this, 'ajax_send_courier' ] );

        // Bulk actions on WooCommerce Orders (Legacy + HPOS).
        add_filter( 'bulk_actions-edit-shop_order', [ $this, 'register_bulk_actions' ] );
        add_filter( 'handle_bulk_actions-edit-shop_order', [ $this, 'handle_bulk_actions' ], 10, 3 );
        add_filter( 'bulk_actions-woocommerce_page_wc-orders', [ $this, 'register_bulk_actions' ] );
        add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', [ $this, 'handle_bulk_actions' ], 10, 3 );

        // REST API Webhooks for Steadfast & Pathao.
        add_action( 'rest_api_init', [ $this, 'register_webhooks' ] );
    }

    public function render_metabox_dispatch( WC_Order $order ) {
        $sf_cid = $order->get_meta( '_zycom_steadfast_cid' );
        $sf_trk = $order->get_meta( '_zycom_steadfast_tracking' );
        $pt_cid = $order->get_meta( '_zycom_pathao_cid' );

        echo '<hr><p><strong>' . esc_html__( 'Courier Dispatch:', 'zycom-order-guard' ) . '</strong></p>';

        if ( $sf_cid ) {
            echo '<p class="zy-courier-sent"><strong>Steadfast:</strong> #' . esc_html( $sf_cid ) . ( $sf_trk ? ' (' . esc_html( $sf_trk ) . ')' : '' ) . '</p>';
        } elseif ( ZYCOM_Helpers::get_setting( 'steadfast_enabled' ) ) {
            echo '<p><button type="button" class="button button-primary zy-btn-send-courier" data-provider="steadfast" data-order-id="' . (int) $order->get_id() . '">' . esc_html__( 'Send to Steadfast', 'zycom-order-guard' ) . '</button></p>';
        }

        if ( $pt_cid ) {
            echo '<p class="zy-courier-sent"><strong>Pathao:</strong> #' . esc_html( $pt_cid ) . '</p>';
        } elseif ( ZYCOM_Helpers::get_setting( 'pathao_enabled' ) ) {
            echo '<p><button type="button" class="button zy-btn-send-courier" data-provider="pathao" data-order-id="' . (int) $order->get_id() . '">' . esc_html__( 'Send to Pathao', 'zycom-order-guard' ) . '</button></p>';
        }

        if ( ! ZYCOM_Helpers::get_setting( 'steadfast_enabled' ) && ! ZYCOM_Helpers::get_setting( 'pathao_enabled' ) ) {
            echo '<p class="description">' . esc_html__( 'Enable Steadfast or Pathao in ZYCOM Guard > Settings.', 'zycom-order-guard' ) . '</p>';
        }
    }

    public function register_bulk_actions( $actions ) {
        if ( ZYCOM_Helpers::get_setting( 'steadfast_enabled' ) ) {
            $actions['zycom_send_steadfast'] = __( 'ZYCOM: Send to Steadfast', 'zycom-order-guard' );
        }
        if ( ZYCOM_Helpers::get_setting( 'pathao_enabled' ) ) {
            $actions['zycom_send_pathao'] = __( 'ZYCOM: Send to Pathao', 'zycom-order-guard' );
        }
        return $actions;
    }

    public function handle_bulk_actions( $redirect_to, $action, $post_ids ) {
        if ( $action === 'zycom_send_steadfast' ) {
            $sent = 0;
            foreach ( $post_ids as $oid ) {
                $res = $this->send_to_steadfast( (int) $oid );
                if ( ! is_wp_error( $res ) ) {
                    $sent++;
                }
            }
            return add_query_arg( 'zycom_courier_sent', $sent, $redirect_to );
        }
        if ( $action === 'zycom_send_pathao' ) {
            $sent = 0;
            foreach ( $post_ids as $oid ) {
                $res = $this->send_to_pathao( (int) $oid );
                if ( ! is_wp_error( $res ) ) {
                    $sent++;
                }
            }
            return add_query_arg( 'zycom_courier_sent', $sent, $redirect_to );
        }
        return $redirect_to;
    }

    public function ajax_send_courier() {
        check_ajax_referer( 'zycom_og_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }
        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';

        if ( $provider === 'steadfast' ) {
            $res = $this->send_to_steadfast( $order_id );
        } elseif ( $provider === 'pathao' ) {
            $res = $this->send_to_pathao( $order_id );
        } else {
            wp_send_json_error( [ 'message' => 'Unknown courier provider' ], 400 );
        }

        if ( is_wp_error( $res ) ) {
            wp_send_json_error( [ 'message' => $res->get_error_message() ], 400 );
        }
        wp_send_json_success( $res );
    }

    public function send_to_steadfast( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new WP_Error( 'invalid_order', 'Order not found.' );
        }
        if ( $order->get_meta( '_zycom_steadfast_cid' ) ) {
            return [ 'consignment_id' => $order->get_meta( '_zycom_steadfast_cid' ), 'already_sent' => true ];
        }

        $api_key    = ZYCOM_Helpers::get_setting( 'steadfast_api_key' );
        $secret_key = ZYCOM_Helpers::get_setting( 'steadfast_secret_key' );
        if ( empty( $api_key ) || empty( $secret_key ) ) {
            return new WP_Error( 'missing_creds', 'Steadfast API Key / Secret Key not configured.' );
        }

        $phone   = ZYCOM_Helpers::normalize_phone( $order->get_billing_phone() );
        $address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ', ' . $order->get_billing_city() );
        $is_cod  = ( $order->get_payment_method() === 'cod' || ! $order->is_paid() );
        $cod     = $is_cod ? (float) $order->get_total() : 0.0;

        $payload = [
            'invoice'           => (string) $order->get_order_number(),
            'recipient_name'    => trim( $order->get_formatted_billing_full_name() ) ?: 'Customer',
            'recipient_phone'   => $phone,
            'recipient_address' => $address,
            'cod_amount'        => $cod,
            'note'              => $order->get_customer_note(),
        ];

        $resp = wp_remote_post( 'https://portal.steadfast.com.bd/api/v1/create_order', [
            'timeout' => 15,
            'headers' => [
                'Api-Key'      => $api_key,
                'Secret-Key'   => $secret_key,
                'Content-Type' => 'application/json',
            ],
            'body'    => wp_json_encode( $payload ),
        ] );

        if ( is_wp_error( $resp ) ) {
            return $resp;
        }
        $json = json_decode( wp_remote_retrieve_body( $resp ), true );
        if ( empty( $json['consignment']['consignment_id'] ) ) {
            $err = $json['message'] ?? 'Steadfast API error';
            return new WP_Error( 'steadfast_error', is_string( $err ) ? $err : wp_json_encode( $err ) );
        }

        $cid = (string) $json['consignment']['consignment_id'];
        $trk = (string) ( $json['consignment']['tracking_code'] ?? '' );

        $order->update_meta_data( '_zycom_steadfast_cid', $cid );
        $order->update_meta_data( '_zycom_steadfast_tracking', $trk );
        $order->add_order_note( sprintf( 'ZYCOM Steadfast parcel created. Consignment ID: %s | Tracking: %s', $cid, $trk ) );
        $order->save();

        return [ 'consignment_id' => $cid, 'tracking_code' => $trk ];
    }

    private function get_pathao_base_url() {
        return ZYCOM_Helpers::get_setting( 'pathao_sandbox' )
            ? 'https://courier-api-sandbox.pathao.com'
            : 'https://api-hermes.pathao.com';
    }

    private function get_pathao_token() {
        $cached = get_transient( 'zycom_pathao_access_token' );
        if ( ! empty( $cached ) ) {
            return ZYCOM_Crypto::decrypt( $cached );
        }

        $client_id     = ZYCOM_Helpers::get_setting( 'pathao_client_id' );
        $client_secret = ZYCOM_Helpers::get_setting( 'pathao_client_secret' );
        $username      = ZYCOM_Helpers::get_setting( 'pathao_username' );
        $password      = ZYCOM_Helpers::get_setting( 'pathao_password' );

        if ( empty( $client_id ) || empty( $client_secret ) || empty( $username ) || empty( $password ) ) {
            return new WP_Error( 'missing_creds', 'Pathao credentials not configured.' );
        }

        $resp = wp_remote_post( $this->get_pathao_base_url() . '/aladdin/api/v1/issue-token', [
            'timeout' => 15,
            'headers' => [ 'Content-Type' => 'application/json', 'Accept' => 'application/json' ],
            'body'    => wp_json_encode( [
                'client_id'     => $client_id,
                'client_secret' => $client_secret,
                'grant_type'    => 'password',
                'username'      => $username,
                'password'      => $password,
            ] ),
        ] );

        if ( is_wp_error( $resp ) ) {
            return $resp;
        }
        $json = json_decode( wp_remote_retrieve_body( $resp ), true );
        if ( empty( $json['access_token'] ) ) {
            return new WP_Error( 'pathao_auth_error', $json['message'] ?? 'Pathao authentication failed.' );
        }

        $ttl = max( 300, (int) ( $json['expires_in'] ?? 3600 ) - 120 );
        set_transient( 'zycom_pathao_access_token', ZYCOM_Crypto::encrypt( $json['access_token'] ), $ttl );
        return $json['access_token'];
    }

    public function send_to_pathao( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new WP_Error( 'invalid_order', 'Order not found.' );
        }
        if ( $order->get_meta( '_zycom_pathao_cid' ) ) {
            return [ 'consignment_id' => $order->get_meta( '_zycom_pathao_cid' ), 'already_sent' => true ];
        }

        $token    = $this->get_pathao_token();
        if ( is_wp_error( $token ) ) {
            return $token;
        }
        $store_id = (int) ZYCOM_Helpers::get_setting( 'pathao_store_id' );
        if ( ! $store_id ) {
            return new WP_Error( 'missing_store_id', 'Pathao Store ID is required.' );
        }

        $phone   = ZYCOM_Helpers::normalize_phone( $order->get_billing_phone() );
        $address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ', ' . $order->get_billing_city() );
        $is_cod  = ( $order->get_payment_method() === 'cod' || ! $order->is_paid() );
        $cod     = $is_cod ? (int) round( (float) $order->get_total() ) : 0;

        $qty = 0;
        foreach ( $order->get_items() as $item ) {
            $qty += (int) $item->get_quantity();
        }

        $payload = [
            'store_id'            => $store_id,
            'merchant_order_id'   => (string) $order->get_order_number(),
            'recipient_name'      => trim( $order->get_formatted_billing_full_name() ) ?: 'Customer',
            'recipient_phone'     => $phone,
            'recipient_address'   => mb_substr( $address, 0, 220 ),
            'delivery_type'       => 48, // Normal delivery.
            'item_type'           => 2,  // Parcel.
            'item_quantity'       => max( 1, $qty ),
            'item_weight'         => 0.5,
            'amount_to_collect'   => $cod,
            'special_instruction' => $order->get_customer_note(),
        ];

        $resp = wp_remote_post( $this->get_pathao_base_url() . '/aladdin/api/v1/orders', [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => wp_json_encode( $payload ),
        ] );

        if ( is_wp_error( $resp ) ) {
            return $resp;
        }
        $json = json_decode( wp_remote_retrieve_body( $resp ), true );
        $cid  = $json['data']['consignment_id'] ?? '';
        if ( empty( $cid ) ) {
            return new WP_Error( 'pathao_error', $json['message'] ?? 'Pathao order creation failed.' );
        }

        $order->update_meta_data( '_zycom_pathao_cid', (string) $cid );
        $order->add_order_note( sprintf( 'ZYCOM Pathao parcel created. Consignment ID: %s', $cid ) );
        $order->save();

        return [ 'consignment_id' => (string) $cid ];
    }

    // --- Signed Webhooks ---

    public function register_webhooks() {
        register_rest_route( 'zycom/v1', '/webhook/steadfast', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_steadfast_webhook' ],
            'permission_callback' => '__return_true', // Verified inside via secret token.
        ] );
        register_rest_route( 'zycom/v1', '/webhook/pathao', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_pathao_webhook' ],
            'permission_callback' => '__return_true', // Verified inside via X-Pathao-Signature.
        ] );
    }

    public function handle_steadfast_webhook( WP_REST_Request $request ) {
        if ( ! ZYCOM_Helpers::get_setting( 'steadfast_enabled' ) ) {
            return new WP_REST_Response( [ 'error' => 'Steadfast integration disabled' ], 403 );
        }
        $secret = (string) ZYCOM_Helpers::get_setting( 'steadfast_webhook_secret' );
        $auth   = (string) $request->get_header( 'authorization' );
        $token  = preg_replace( '/^Bearer\s+/i', '', $auth );

        if ( $secret === '' || ! hash_equals( $secret, (string) $token ) ) {
            return new WP_REST_Response( [ 'error' => 'Unauthorized' ], 401 );
        }

        $data   = $request->get_json_params();
        $cid    = sanitize_text_field( (string) ( $data['consignment_id'] ?? '' ) );
        $status = sanitize_key( (string) ( $data['status'] ?? '' ) );

        if ( ! $cid ) {
            return new WP_REST_Response( [ 'error' => 'Missing consignment_id' ], 400 );
        }

        $orders = wc_get_orders( [
            'limit'      => 1,
            'meta_key'   => '_zycom_steadfast_cid',
            'meta_value' => $cid,
        ] );
        if ( empty( $orders ) ) {
            return new WP_REST_Response( [ 'ok' => true, 'matched' => false ], 200 );
        }

        $order = $orders[0];
        $order->add_order_note( sprintf( 'Steadfast Webhook Status: %s', $status ) );
        if ( $status === 'delivered' ) {
            $order->update_status( 'completed', 'Auto-completed via Steadfast webhook.' );
        } elseif ( $status === 'cancelled' ) {
            $order->update_status( 'cancelled', 'Auto-cancelled via Steadfast webhook.' );
        }
        $order->save();

        return new WP_REST_Response( [ 'ok' => true, 'order_id' => $order->get_id() ], 200 );
    }

    public function handle_pathao_webhook( WP_REST_Request $request ) {
        if ( ! ZYCOM_Helpers::get_setting( 'pathao_enabled' ) ) {
            return new WP_REST_Response( [ 'error' => 'Pathao integration disabled' ], 403 );
        }
        $secret = (string) ZYCOM_Helpers::get_setting( 'pathao_webhook_secret' );
        $sig    = (string) $request->get_header( 'x-pathao-signature' );

        if ( $secret === '' || ! hash_equals( $secret, $sig ) ) {
            return new WP_REST_Response( [ 'error' => 'Unauthorized' ], 401 );
        }

        $data   = $request->get_json_params();
        $cid    = sanitize_text_field( (string) ( $data['consignment_id'] ?? '' ) );
        $event  = sanitize_key( (string) ( $data['event'] ?? ( $data['order_status'] ?? '' ) ) );

        if ( ! $cid ) {
            return new WP_REST_Response( [ 'error' => 'Missing consignment_id' ], 400 );
        }

        $orders = wc_get_orders( [
            'limit'      => 1,
            'meta_key'   => '_zycom_pathao_cid',
            'meta_value' => $cid,
        ] );
        if ( empty( $orders ) ) {
            return new WP_REST_Response( [ 'ok' => true, 'matched' => false ], 200 );
        }

        $order = $orders[0];
        $order->add_order_note( sprintf( 'Pathao Webhook Event: %s', $event ) );
        if ( strpos( $event, 'delivered' ) !== false ) {
            $order->update_status( 'completed', 'Auto-completed via Pathao webhook.' );
        } elseif ( strpos( $event, 'cancelled' ) !== false || strpos( $event, 'returned' ) !== false ) {
            $order->update_status( 'cancelled', 'Auto-cancelled via Pathao webhook.' );
        }
        $order->save();

        return new WP_REST_Response( [ 'ok' => true, 'order_id' => $order->get_id() ], 200 );
    }
}
