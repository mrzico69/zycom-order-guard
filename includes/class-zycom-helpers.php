<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZYCOM_Helpers {

    const OPTION_KEY = 'zycom_og_settings';

    private static $secret_fields = [
        'bdcourier_api_key',
        'steadfast_api_key',
        'steadfast_secret_key',
        'steadfast_webhook_secret',
        'pathao_client_id',
        'pathao_client_secret',
        'pathao_password',
        'pathao_webhook_secret',
        'sms_api_key',
        'vpn_api_key',
        'zycom_sync_secret',
    ];

    public static function default_settings() {
        return [
            'brand_name'               => 'ZYCOM',
            'whatsapp_template'        => "আসসালামু আলাইকুম {name}, {brand}-এ আপনার অর্ডারটি অসম্পূর্ণ রয়েছে। কার্টে থাকা পণ্য ({items}, মোট {total}) কনফার্ম করতে চাইলে অনুগ্রহ করে রিপ্লাই দিন।",
            'incomplete_enabled'       => 1,
            'bdcourier_api_key'        => '',
            'bdcourier_cache_hours'    => 12,
            'smart_filter_enabled'     => 1,
            'min_dp_percent'           => 60,
            'min_parcels_for_filter'   => 2,
            'low_dp_action'            => 'otp', // 'block' or 'otp'
            'low_dp_block_message'     => 'দুঃখিত, আপনার ডেলিভারি হিস্ট্রি অনুমোদিত সীমার নিচে থাকায় এই অর্ডারটি গ্রহণ করা সম্ভব হচ্ছে না।',
            'enforce_bd_phone'         => 1,
            'vpn_block_enabled'        => 1,
            'vpn_action'               => 'block', // 'block' or 'flag'
            'vpn_api_provider'         => 'none',  // 'none', 'proxycheck', 'ipapi'
            'vpn_api_key'              => '',
            'vpn_block_message'        => 'নিরাপত্তার কারণে VPN বা Proxy সংযোগ থেকে অর্ডার গ্রহণ করা হয় না। অনুগ্রহ করে VPN বন্ধ করে আবার চেষ্টা করুন।',
            'repeat_block_enabled'     => 1,
            'repeat_cooldown_minutes'  => 30,
            'repeat_max_active_orders' => 2,
            'repeat_block_message'     => 'আপনার এই নম্বর থেকে ইতিমধ্যে একটি অর্ডার প্রক্রিয়াধীন রয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',
            'auto_fraud_block'         => 1,
            'fraud_risk_threshold'     => 75,
            'sms_provider'             => 'custom', // 'bulksmsbd', 'greenweb', 'custom', 'email_fallback'
            'sms_api_url'              => '',
            'sms_api_key'              => '',
            'sms_sender_id'            => '',
            'sms_template'             => 'Your {brand} verification OTP is {otp}. Valid for 5 minutes.',
            'steadfast_enabled'        => 0,
            'steadfast_api_key'        => '',
            'steadfast_secret_key'     => '',
            'steadfast_webhook_secret' => '',
            'pathao_enabled'           => 0,
            'pathao_sandbox'           => 0,
            'pathao_client_id'         => '',
            'pathao_client_secret'     => '',
            'pathao_username'          => '',
            'pathao_password'          => '',
            'pathao_store_id'          => '',
            'pathao_webhook_secret'    => '',
            'zycom_sync_webhook_url'   => '',
            'zycom_sync_secret'        => '',
            'delete_data_on_uninstall' => 0,
        ];
    }

    public static function get_settings( $decrypt = true ) {
        $saved    = get_option( self::OPTION_KEY, [] );
        $settings = wp_parse_args( is_array( $saved ) ? $saved : [], self::default_settings() );
        if ( $decrypt ) {
            foreach ( self::$secret_fields as $field ) {
                if ( ! empty( $settings[ $field ] ) ) {
                    $settings[ $field ] = ZYCOM_Crypto::decrypt( $settings[ $field ] );
                }
            }
        }
        return $settings;
    }

    public static function get_setting( $key, $default = '' ) {
        $all = self::get_settings( true );
        return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
    }

    public static function save_settings( array $new_values ) {
        $current  = get_option( self::OPTION_KEY, [] );
        $defaults = self::default_settings();
        $merged   = wp_parse_args( is_array( $current ) ? $current : [], $defaults );

        foreach ( $defaults as $key => $def ) {
            if ( ! array_key_exists( $key, $new_values ) ) {
                continue;
            }
            $val = $new_values[ $key ];
            if ( in_array( $key, self::$secret_fields, true ) ) {
                $val = trim( (string) $val );
                if ( $val === '********' ) {
                    continue; // Keep existing encrypted secret.
                }
                $merged[ $key ] = $val !== '' ? ZYCOM_Crypto::encrypt( $val ) : '';
            } elseif ( is_int( $def ) ) {
                $merged[ $key ] = (int) $val;
            } elseif ( is_string( $def ) ) {
                if ( strpos( $key, '_url' ) !== false ) {
                    $merged[ $key ] = esc_url_raw( $val );
                } elseif ( strpos( $key, 'template' ) !== false || strpos( $key, 'message' ) !== false ) {
                    $merged[ $key ] = sanitize_textarea_field( $val );
                } else {
                    $merged[ $key ] = sanitize_text_field( $val );
                }
            }
        }

        update_option( self::OPTION_KEY, $merged );
        return self::get_settings( true );
    }

    public static function get_secret_fields() {
        return self::$secret_fields;
    }

    public static function normalize_phone( $raw ) {
        $ascii = strtr( (string) $raw, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ] );
        $digits = preg_replace( '/[^0-9]/', '', $ascii );
        if ( strpos( $digits, '880' ) === 0 && strlen( $digits ) === 13 ) {
            $digits = substr( $digits, 2 );
        } elseif ( strpos( $digits, '00880' ) === 0 && strlen( $digits ) === 15 ) {
            $digits = substr( $digits, 4 );
        }
        if ( strlen( $digits ) === 10 && strpos( $digits, '1' ) === 0 ) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    public static function is_valid_bd_phone( $phone ) {
        $norm = self::normalize_phone( $phone );
        return (bool) preg_match( '/^01[3-9]\d{8}$/', $norm );
    }

    /**
     * Return common BD phone format variants for WooCommerce order queries.
     */
    public static function phone_variants( $raw_phone ) {
        $norm = self::normalize_phone( $raw_phone );
        if ( strlen( $norm ) < 7 ) {
            return [];
        }
        return array_values( array_unique( array_filter( [
            $norm,
            '+88' . $norm,
            '88' . $norm,
            substr( $norm, 1 ),
        ] ) ) );
    }

    /**
     * Query WooCommerce orders across phone variants (HPOS + Legacy CPT compatible).
     */
    public static function query_orders_by_phone( $raw_phone, array $extra_args = [] ) {
        $variants = self::phone_variants( $raw_phone );
        if ( empty( $variants ) ) {
            return [];
        }

        $orders_by_id = [];
        $limit        = isset( $extra_args['limit'] ) ? (int) $extra_args['limit'] : 40;
        $return_ids   = isset( $extra_args['return'] ) && $extra_args['return'] === 'ids';

        foreach ( $variants as $variant ) {
            $args = array_merge( [
                'limit'         => $limit,
                'orderby'       => 'date',
                'order'         => 'DESC',
                'billing_phone' => $variant,
            ], $extra_args );

            foreach ( wc_get_orders( $args ) as $item ) {
                $oid = $return_ids ? (int) $item : ( $item instanceof WC_Order ? $item->get_id() : 0 );
                if ( $oid && ! isset( $orders_by_id[ $oid ] ) ) {
                    $orders_by_id[ $oid ] = $item;
                }
            }
        }

        if ( ! $return_ids ) {
            uasort( $orders_by_id, function ( $a, $b ) {
                $ta = $a->get_date_created() ? $a->get_date_created()->getTimestamp() : 0;
                $tb = $b->get_date_created() ? $b->get_date_created()->getTimestamp() : 0;
                return $tb <=> $ta;
            } );
        }

        return array_slice( array_values( $orders_by_id ), 0, $limit );
    }

    public static function get_client_ip() {
        $remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';
        // Trust CF-Connecting-IP when Cloudflare header is present, or X-Forwarded-For on local/reverse-proxy.
        if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && ! empty( $_SERVER['HTTP_CF_RAY'] ) ) {
            $cf_ip = trim( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] );
            if ( filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
                return $cf_ip;
            }
        }
        if ( in_array( $remote, [ '127.0.0.1', '::1' ], true ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $parts = explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'] );
            $ip    = trim( $parts[0] );
            if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                return $ip;
            }
        }
        return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
    }

    public static function sanitize_csv_cell( $value ) {
        $str = (string) $value;
        if ( $str !== '' && preg_match( '/^[=+\-@\t\r]/', $str ) ) {
            return "'" . $str;
        }
        return $str;
    }

    public static function format_price( $amount ) {
        if ( function_exists( 'wc_price' ) ) {
            return wp_strip_all_tags( wc_price( (float) $amount ) );
        }
        return number_format( (float) $amount, 2 );
    }

    public static function send_zycom_sync_event( $event_type, array $payload ) {
        $url    = self::get_setting( 'zycom_sync_webhook_url' );
        $secret = self::get_setting( 'zycom_sync_secret' );
        if ( empty( $url ) ) {
            return;
        }
        $body = wp_json_encode( [
            'event'     => $event_type,
            'site_url'  => home_url(),
            'brand'     => self::get_setting( 'brand_name', 'ZYCOM' ),
            'timestamp' => current_time( 'c' ),
            'data'      => $payload,
        ] );
        $headers = [ 'Content-Type' => 'application/json' ];
        if ( $secret !== '' ) {
            $headers['X-ZYCOM-Signature'] = hash_hmac( 'sha256', (string) $body, $secret );
        }
        wp_remote_post( $url, [
            'timeout'  => 5,
            'blocking' => false,
            'headers'  => $headers,
            'body'     => $body,
        ] );
    }
}
