<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZYCOM_Fraud_Guard {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Classic checkout validation.
        add_action( 'woocommerce_after_checkout_validation', [ $this, 'validate_classic_checkout' ], 20, 2 );
        // WooCommerce Block Checkout (Store API) validation.
        add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ $this, 'validate_block_checkout' ], 20, 2 );

        // OTP AJAX endpoints.
        add_action( 'wp_ajax_zycom_send_otp', [ $this, 'ajax_send_otp' ] );
        add_action( 'wp_ajax_nopriv_zycom_send_otp', [ $this, 'ajax_send_otp' ] );
        add_action( 'wp_ajax_zycom_verify_otp', [ $this, 'ajax_verify_otp' ] );
        add_action( 'wp_ajax_nopriv_zycom_verify_otp', [ $this, 'ajax_verify_otp' ] );

        // Consume OTP verification once order succeeds (Classic + Block Checkout).
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'consume_otp_on_order' ], 20, 3 );
        add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'consume_otp_on_order_obj' ], 20, 1 );
    }

    public function consume_otp_on_order( $order_id, $posted_data = [], $order = null ) {
        if ( ! $order ) {
            $order = wc_get_order( $order_id );
        }
        $this->consume_otp_on_order_obj( $order );
    }

    public function consume_otp_on_order_obj( $order ) {
        if ( ! $order instanceof WC_Order ) {
            return;
        }
        $phone = ZYCOM_Helpers::normalize_phone( $order->get_billing_phone() );
        if ( $phone ) {
            delete_transient( 'zycom_otp_ok_' . md5( $phone ) );
        }
    }

    public function validate_classic_checkout( $data, $errors ) {
        $phone = isset( $data['billing_phone'] ) ? $data['billing_phone'] : '';
        $email = isset( $data['billing_email'] ) ? $data['billing_email'] : '';
        $res   = $this->evaluate_checkout( $phone, $email );

        if ( is_wp_error( $res ) ) {
            $errors->add( 'zycom_guard_' . $res->get_error_code(), $res->get_error_message() );
        }
    }

    public function validate_block_checkout( $order, $request ) {
        if ( ! $order instanceof WC_Order ) {
            return;
        }
        $res = $this->evaluate_checkout( $order->get_billing_phone(), $order->get_billing_email() );
        if ( is_wp_error( $res ) ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'zycom_guard_' . $res->get_error_code(),
                $res->get_error_message(),
                400
            );
        }
    }

    /**
     * Core Fraud, VPN, Repeat, and Smart DP% evaluation.
     */
    public function evaluate_checkout( $raw_phone, $email = '' ) {
        $phone = ZYCOM_Helpers::normalize_phone( $raw_phone );
        $ip    = ZYCOM_Helpers::get_client_ip();

        // 1. Blocklist check.
        if ( $this->is_blocked( 'phone', $phone ) || $this->is_blocked( 'ip', $ip ) ) {
            $this->log_event( $phone, $ip, 'blocklist', 'blocked', 100, null, 0, 'Matched active blocklist.' );
            return new WP_Error( 'blocked', __( 'দুঃখিত, নিরাপত্তাজনিত কারণে আপনার অর্ডারটি গ্রহণ করা সম্ভব হচ্ছে না।', 'zycom-order-guard' ) );
        }

        // 2. BD Phone validation.
        if ( ZYCOM_Helpers::get_setting( 'enforce_bd_phone', 1 ) && ! ZYCOM_Helpers::is_valid_bd_phone( $phone ) ) {
            $this->log_event( $phone, $ip, 'invalid_phone', 'blocked', 40, null, 0, 'Invalid BD phone format: ' . $raw_phone );
            return new WP_Error( 'invalid_phone', __( 'অনুগ্রহ করে একটি সঠিক ১১ ডিজিটের বাংলাদেশি মোবাইল নম্বর দিন (যেমন: 017XXXXXXXX)।', 'zycom-order-guard' ) );
        }

        $risk_score = 0;
        $is_vpn     = 0;

        // 3. VPN / Proxy check.
        if ( ZYCOM_Helpers::get_setting( 'vpn_block_enabled', 1 ) ) {
            $vpn_check = $this->detect_vpn( $ip );
            if ( $vpn_check ) {
                $is_vpn      = 1;
                $risk_score += 50;
                if ( ZYCOM_Helpers::get_setting( 'vpn_action', 'block' ) === 'block' ) {
                    $this->log_event( $phone, $ip, 'vpn_proxy', 'blocked', $risk_score, null, 1, 'VPN/Proxy detected.' );
                    $this->maybe_auto_block( $phone, $ip, $risk_score, 'VPN/Proxy detected' );
                    return new WP_Error( 'vpn_blocked', ZYCOM_Helpers::get_setting( 'vpn_block_message' ) );
                }
                $this->log_event( $phone, $ip, 'vpn_proxy', 'flagged', $risk_score, null, 1, 'VPN/Proxy flagged.' );
            }
        }

        // 4. Repeat Order Blocker.
        if ( ZYCOM_Helpers::get_setting( 'repeat_block_enabled', 1 ) ) {
            $repeat_hit = $this->check_repeat_orders( $phone, $ip );
            if ( $repeat_hit ) {
                $risk_score += 40;
                $this->log_event( $phone, $ip, 'repeat_order', 'blocked', $risk_score, null, $is_vpn, $repeat_hit );
                $this->maybe_auto_block( $phone, $ip, $risk_score, 'Excessive repeat order attempts' );
                return new WP_Error( 'repeat_order', ZYCOM_Helpers::get_setting( 'repeat_block_message' ) );
            }
        }

        // 5. Smart Order Filter (BD Courier DP%).
        $dp_ratio = null;
        if ( ZYCOM_Helpers::get_setting( 'smart_filter_enabled', 1 ) && ZYCOM_Helpers::get_setting( 'bdcourier_api_key' ) !== '' ) {
            $courier = ZYCOM_BD_Courier::instance()->check_phone( $phone, false );
            if ( is_array( $courier ) ) {
                $dp_ratio     = (float) $courier['dp_ratio'];
                $total_parcel = (int) $courier['total_parcel'];
                $min_parcels  = (int) ZYCOM_Helpers::get_setting( 'min_parcels_for_filter', 2 );
                $min_dp       = (float) ZYCOM_Helpers::get_setting( 'min_dp_percent', 60 );

                if ( $total_parcel >= $min_parcels && $dp_ratio < $min_dp ) {
                    $risk_score += 45;
                    $action      = ZYCOM_Helpers::get_setting( 'low_dp_action', 'otp' );

                    if ( $action === 'block' ) {
                        $this->log_event( $phone, $ip, 'low_dp_block', 'blocked', $risk_score, $dp_ratio, $is_vpn, "DP% {$dp_ratio}% < {$min_dp}%" );
                        $this->maybe_auto_block( $phone, $ip, $risk_score, "Low DP% ({$dp_ratio}%)" );
                        return new WP_Error( 'low_dp', ZYCOM_Helpers::get_setting( 'low_dp_block_message' ) );
                    }

                    // Action = OTP verification.
                    if ( ! $this->is_phone_otp_verified( $phone ) ) {
                        $this->log_event( $phone, $ip, 'low_dp_otp', 'otp_required', $risk_score, $dp_ratio, $is_vpn, "OTP required for DP% {$dp_ratio}%" );
                        return new WP_Error( 'otp_required', 'ZYCOM_OTP_REQUIRED:' . $phone );
                    }
                }
            }
        }

        $this->maybe_auto_block( $phone, $ip, $risk_score, 'Cumulative fraud risk score exceeded' );
        return true;
    }

    public function is_blocked( $type, $value ) {
        if ( empty( $value ) ) {
            return false;
        }
        global $wpdb;
        $table = ZYCOM_DB::table_blocklist();
        $now   = current_time( 'mysql', true );
        $row   = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE block_type = %s AND block_value = %s AND is_active = 1 AND (expires_at IS NULL OR expires_at > %s) LIMIT 1",
                $type,
                $value,
                $now
            )
        );
        return ! empty( $row );
    }

    public function add_to_blocklist( $type, $value, $reason = '', $source = 'auto_fraud', $hours = 0 ) {
        if ( empty( $value ) ) {
            return false;
        }
        global $wpdb;
        $table   = ZYCOM_DB::table_blocklist();
        $now     = current_time( 'mysql', true );
        $expires = $hours > 0 ? gmdate( 'Y-m-d H:i:s', time() + ( $hours * HOUR_IN_SECONDS ) ) : null;

        return $wpdb->replace(
            $table,
            [
                'block_type'  => $type,
                'block_value' => $value,
                'reason'      => mb_substr( $reason, 0, 255 ),
                'source'      => $source,
                'is_active'   => 1,
                'expires_at'  => $expires,
                'created_at'  => $now,
            ]
        );
    }

    private function maybe_auto_block( $phone, $ip, $risk_score, $reason ) {
        if ( ! ZYCOM_Helpers::get_setting( 'auto_fraud_block', 1 ) ) {
            return;
        }
        $threshold = (int) ZYCOM_Helpers::get_setting( 'fraud_risk_threshold', 75 );
        if ( $risk_score >= $threshold ) {
            if ( $phone ) {
                $this->add_to_blocklist( 'phone', $phone, $reason, 'auto_fraud', 168 ); // 7 days.
            }
            if ( $ip ) {
                $this->add_to_blocklist( 'ip', $ip, $reason, 'auto_fraud', 48 ); // 48 hours.
            }
            ZYCOM_Helpers::send_zycom_sync_event( 'fraud_auto_blocked', [
                'phone'      => $phone,
                'ip'         => $ip,
                'risk_score' => $risk_score,
                'reason'     => $reason,
            ] );
        }
    }

    private function detect_vpn( $ip ) {
        if ( empty( $ip ) || in_array( $ip, [ '127.0.0.1', '::1' ], true ) ) {
            return false;
        }

        // 1. Proxy header heuristics.
        $proxy_headers = [ 'HTTP_VIA', 'HTTP_PROXY_CONNECTION', 'HTTP_XPROXY_CONNECTION', 'HTTP_PC_REMOTE_ADDR' ];
        foreach ( $proxy_headers as $h ) {
            if ( ! empty( $_SERVER[ $h ] ) ) {
                return true;
            }
        }
        if ( isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) && strtoupper( (string) $_SERVER['HTTP_CF_IPCOUNTRY'] ) === 'T1' ) {
            return true; // Tor exit node via Cloudflare.
        }

        // 2. Optional IP intelligence API (cached 24h).
        $provider = ZYCOM_Helpers::get_setting( 'vpn_api_provider', 'none' );
        if ( $provider === 'none' ) {
            return false;
        }

        $cache_key = 'zycom_vpn_' . md5( $ip );
        $cached    = get_transient( $cache_key );
        if ( $cached !== false ) {
            return $cached === 'yes';
        }

        $is_vpn  = false;
        $api_key = ZYCOM_Helpers::get_setting( 'vpn_api_key' );

        if ( $provider === 'proxycheck' && $api_key !== '' ) {
            $resp = wp_remote_get( "https://proxycheck.io/v2/{$ip}?key=" . rawurlencode( $api_key ) . '&vpn=1', [ 'timeout' => 5 ] );
            if ( ! is_wp_error( $resp ) ) {
                $json = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( isset( $json[ $ip ]['proxy'] ) && $json[ $ip ]['proxy'] === 'yes' ) {
                    $is_vpn = true;
                }
            }
        } elseif ( $provider === 'ipapi' ) {
            $resp = wp_remote_get( "http://ip-api.com/json/{$ip}?fields=status,proxy,hosting", [ 'timeout' => 5 ] );
            if ( ! is_wp_error( $resp ) ) {
                $json = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( ! empty( $json['proxy'] ) || ! empty( $json['hosting'] ) ) {
                    $is_vpn = true;
                }
            }
        }

        set_transient( $cache_key, $is_vpn ? 'yes' : 'no', DAY_IN_SECONDS );
        return $is_vpn;
    }

    private function check_repeat_orders( $phone, $ip ) {
        $cooldown_mins = max( 0, (int) ZYCOM_Helpers::get_setting( 'repeat_cooldown_minutes', 30 ) );
        $max_active    = max( 1, (int) ZYCOM_Helpers::get_setting( 'repeat_max_active_orders', 2 ) );

        if ( $cooldown_mins > 0 && $phone ) {
            $after  = gmdate( 'Y-m-d H:i:s', time() - ( $cooldown_mins * MINUTE_IN_SECONDS ) );
            $recent = ZYCOM_Helpers::query_orders_by_phone( $phone, [
                'limit'        => 1,
                'date_created' => '>' . $after,
                'return'       => 'ids',
            ] );
            if ( ! empty( $recent ) ) {
                return "Cooldown active ({$cooldown_mins}m) for phone {$phone}";
            }
        }

        if ( $phone ) {
            $active = ZYCOM_Helpers::query_orders_by_phone( $phone, [
                'limit'  => $max_active + 1,
                'status' => [ 'pending', 'processing', 'on-hold' ],
                'return' => 'ids',
            ] );
            if ( count( $active ) >= $max_active ) {
                return "Max active orders ({$max_active}) reached for phone {$phone}";
            }
        }

        return false;
    }

    private function log_event( $phone, $ip, $rule, $action, $score, $dp, $is_vpn, $details ) {
        global $wpdb;
        $wpdb->insert(
            ZYCOM_DB::table_fraud_logs(),
            [
                'phone'          => $phone,
                'ip_address'     => $ip,
                'rule_triggered' => $rule,
                'action_taken'   => $action,
                'risk_score'     => $score,
                'dp_ratio'       => $dp,
                'is_vpn'         => $is_vpn ? 1 : 0,
                'details'        => $details,
                'created_at'     => current_time( 'mysql' ),
            ]
        );
    }

    // --- OTP Verification Flow ---

    private function is_phone_otp_verified( $phone ) {
        return (bool) get_transient( 'zycom_otp_ok_' . md5( $phone ) );
    }

    public function ajax_send_otp() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'zycom_otp_nonce' ) ) {
            wp_send_json_error( [ 'message' => 'Invalid nonce' ], 403 );
        }
        $phone = ZYCOM_Helpers::normalize_phone( isset( $_POST['phone'] ) ? wp_unslash( $_POST['phone'] ) : '' );
        if ( ! ZYCOM_Helpers::is_valid_bd_phone( $phone ) ) {
            wp_send_json_error( [ 'message' => 'Invalid phone number' ], 400 );
        }

        $ip       = ZYCOM_Helpers::get_client_ip();
        $ip_key   = 'zycom_otp_ip_rl_' . md5( $ip ?: 'unknown' );
        $ip_count = (int) get_transient( $ip_key );
        if ( $ip_count >= 5 ) {
            wp_send_json_error( [ 'message' => __( 'অতিরিক্ত OTP অনুরোধ করা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।', 'zycom-order-guard' ) ], 429 );
        }

        $rate_key = 'zycom_otp_rl_' . md5( $phone );
        if ( get_transient( $rate_key ) ) {
            wp_send_json_error( [ 'message' => __( 'অপেক্ষা করুন, ৬০ সেকেন্ড পর আবার OTP পাঠাতে পারবেন।', 'zycom-order-guard' ) ], 429 );
        }

        $otp  = (string) wp_rand( 100000, 999999 );
        $hash = wp_hash_password( $otp );
        set_transient( 'zycom_otp_code_' . md5( $phone ), [ 'hash' => $hash, 'attempts' => 0 ], 5 * MINUTE_IN_SECONDS );
        set_transient( $rate_key, 1, 60 );
        set_transient( $ip_key, $ip_count + 1, 10 * MINUTE_IN_SECONDS );

        $sent = $this->dispatch_sms_otp( $phone, $otp );
        if ( is_wp_error( $sent ) ) {
            wp_send_json_error( [ 'message' => $sent->get_error_message() ], 500 );
        }
        wp_send_json_success( [ 'message' => __( 'আপনার মোবাইলে OTP পাঠানো হয়েছে।', 'zycom-order-guard' ) ] );
    }

    public function ajax_verify_otp() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'zycom_otp_nonce' ) ) {
            wp_send_json_error( [ 'message' => 'Invalid nonce' ], 403 );
        }
        $phone = ZYCOM_Helpers::normalize_phone( isset( $_POST['phone'] ) ? wp_unslash( $_POST['phone'] ) : '' );
        $code  = isset( $_POST['otp'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_POST['otp'] ) ) : '';

        $key  = 'zycom_otp_code_' . md5( $phone );
        $data = get_transient( $key );
        if ( ! is_array( $data ) || empty( $data['hash'] ) ) {
            wp_send_json_error( [ 'message' => __( 'OTP মেয়াদোত্তীর্ণ হয়েছে। অনুগ্রহ করে নতুন OTP নিন।', 'zycom-order-guard' ) ], 400 );
        }
        if ( (int) $data['attempts'] >= 3 ) {
            delete_transient( $key );
            wp_send_json_error( [ 'message' => __( 'অনেকবার ভুল চেষ্টা করা হয়েছে। নতুন OTP নিন।', 'zycom-order-guard' ) ], 429 );
        }

        if ( ! wp_check_password( $code, $data['hash'] ) ) {
            $data['attempts']++;
            set_transient( $key, $data, 5 * MINUTE_IN_SECONDS );
            wp_send_json_error( [ 'message' => __( 'ভুল OTP কোড।', 'zycom-order-guard' ) ], 400 );
        }

        delete_transient( $key );
        set_transient( 'zycom_otp_ok_' . md5( $phone ), 1, 30 * MINUTE_IN_SECONDS );
        wp_send_json_success( [ 'message' => __( 'OTP ভেরিফিকেশন সফল হয়েছে!', 'zycom-order-guard' ) ] );
    }

    private function dispatch_sms_otp( $phone, $otp ) {
        $provider = ZYCOM_Helpers::get_setting( 'sms_provider', 'custom' );
        $api_url  = ZYCOM_Helpers::get_setting( 'sms_api_url' );
        $api_key  = ZYCOM_Helpers::get_setting( 'sms_api_key' );
        $sender   = ZYCOM_Helpers::get_setting( 'sms_sender_id' );
        $brand    = ZYCOM_Helpers::get_setting( 'brand_name', 'ZYCOM' );
        $msg      = str_replace( [ '{brand}', '{otp}' ], [ $brand, $otp ], ZYCOM_Helpers::get_setting( 'sms_template' ) );

        if ( $provider === 'bulksmsbd' && $api_key !== '' ) {
            $url = add_query_arg( [
                'api_key'  => $api_key,
                'type'     => 'text',
                'number'   => '88' . $phone,
                'senderid' => $sender,
                'message'  => $msg,
            ], 'http://bulksmsbd.net/api/smsapi' );
            $r = wp_remote_get( $url, [ 'timeout' => 10 ] );
            if ( is_wp_error( $r ) ) {
                return $r;
            }
            $code = wp_remote_retrieve_response_code( $r );
            $json = json_decode( wp_remote_retrieve_body( $r ), true );
            if ( $code < 200 || $code >= 300 || ( is_array( $json ) && isset( $json['response_code'] ) && (int) $json['response_code'] !== 202 ) ) {
                return new WP_Error( 'sms_gateway_error', __( 'SMS পাঠানো যায়নি। অনুগ্রহ করে অ্যাডমিনের সাথে যোগাযোগ করুন।', 'zycom-order-guard' ) );
            }
            return true;
        }

        if ( $provider === 'greenweb' && $api_key !== '' ) {
            $r = wp_remote_post( 'https://api.greenweb.com.bd/api.php', [
                'timeout' => 10,
                'body'    => [
                    'token'   => $api_key,
                    'to'      => $phone,
                    'message' => $msg,
                ],
            ] );
            if ( is_wp_error( $r ) ) {
                return $r;
            }
            $code = wp_remote_retrieve_response_code( $r );
            $body = (string) wp_remote_retrieve_body( $r );
            if ( $code < 200 || $code >= 300 || stripos( $body, 'error' ) !== false ) {
                return new WP_Error( 'sms_gateway_error', __( 'SMS পাঠানো যায়নি। অনুগ্রহ করে অ্যাডমিনের সাথে যোগাযোগ করুন।', 'zycom-order-guard' ) );
            }
            return true;
        }

        if ( $provider === 'custom' && $api_url !== '' ) {
            $url  = str_replace( [ '{phone}', '{message}', '{otp}', '{api_key}' ], [ rawurlencode( $phone ), rawurlencode( $msg ), rawurlencode( $otp ), rawurlencode( $api_key ) ], $api_url );
            $r    = wp_remote_get( $url, [ 'timeout' => 10 ] );
            if ( is_wp_error( $r ) ) {
                return $r;
            }
            $code = wp_remote_retrieve_response_code( $r );
            if ( $code < 200 || $code >= 300 ) {
                return new WP_Error( 'sms_gateway_error', __( 'SMS পাঠানো যায়নি (HTTP ' . $code . ')।', 'zycom-order-guard' ) );
            }
            return true;
        }

        return new WP_Error( 'sms_not_configured', __( 'SMS Gateway কনফিগার করা হয়নি। অ্যাডমিনের সাথে যোগাযোগ করুন।', 'zycom-order-guard' ) );
    }
}
