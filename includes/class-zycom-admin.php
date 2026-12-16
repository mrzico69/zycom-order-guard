<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ZYCOM_Admin {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', [ $this, 'register_menus' ], 55 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'in_admin_header', [ $this, 'suppress_foreign_notices' ], 99 );
        add_action( 'admin_post_zycom_og_save_settings', [ $this, 'handle_save_settings' ] );
        add_action( 'admin_post_zycom_og_blocklist_action', [ $this, 'handle_blocklist_action' ] );
        add_action( 'admin_post_zycom_og_export_settings', [ $this, 'handle_export_settings' ] );
        add_action( 'admin_post_zycom_og_import_settings', [ $this, 'handle_import_settings' ] );
    }

    public function suppress_foreign_notices() {
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( strpos( $page, 'zycom-' ) === 0 ) {
            remove_all_actions( 'admin_notices' );
            remove_all_actions( 'all_admin_notices' );
        }
    }

    public function register_menus() {
        global $wpdb;
        $t_inc = ZYCOM_DB::table_incomplete();
        $cnt   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc} WHERE status = 'incomplete'" );
        $badge = $cnt > 0 ? ' <span class="update-plugins count-' . $cnt . '"><span class="plugin-count">' . $cnt . '</span></span>' : '';

        add_menu_page(
            'ZYCOM Order Guard',
            'ZYCOM Guard' . $badge,
            'manage_woocommerce',
            'zycom-order-guard',
            [ $this, 'render_leads_page' ],
            'dashicons-shield-alt',
            56
        );
        add_submenu_page( 'zycom-order-guard', 'Incomplete Orders', 'Incomplete Orders', 'manage_woocommerce', 'zycom-order-guard', [ $this, 'render_leads_page' ] );
        add_submenu_page( 'zycom-order-guard', 'Phone Lookup', 'Phone Lookup', 'manage_woocommerce', 'zycom-og-lookup', [ $this, 'render_lookup_page' ] );
        add_submenu_page( 'zycom-order-guard', 'Fraud & Blocklist', 'Fraud & Blocklist', 'manage_woocommerce', 'zycom-og-fraud', [ $this, 'render_fraud_page' ] );
        add_submenu_page( 'zycom-order-guard', 'Settings & Sync', 'Settings & Sync', 'manage_woocommerce', 'zycom-og-settings', [ $this, 'render_settings_page' ] );
    }

    public function enqueue_assets( $hook ) {
        $is_zycom = strpos( (string) $hook, 'zycom-' ) !== false;
        $is_wc    = in_array( $hook, [ 'edit.php', 'post.php', 'woocommerce_page_wc-orders' ], true );
        if ( ! $is_zycom && ! $is_wc ) {
            return;
        }
        $css = ZYCOM_OG_PATH . 'assets/css/admin.css';
        $js  = ZYCOM_OG_PATH . 'assets/js/admin.js';
        wp_enqueue_style( 'zycom-og-admin', ZYCOM_OG_URL . 'assets/css/admin.css', [], file_exists( $css ) ? (string) filemtime( $css ) : ZYCOM_OG_VERSION );
        wp_enqueue_script( 'zycom-og-admin', ZYCOM_OG_URL . 'assets/js/admin.js', [], file_exists( $js ) ? (string) filemtime( $js ) : ZYCOM_OG_VERSION, true );
        wp_localize_script( 'zycom-og-admin', 'zycomOgAdminCfg', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'zycom_og_admin_nonce' ),
        ] );
    }

    private function render_header( $title, $subtitle = '' ) {
        $brand   = ZYCOM_Helpers::get_setting( 'brand_name', 'ZYCOM' );
        $has_api = ZYCOM_Helpers::get_setting( 'bdcourier_api_key' ) !== '';
        $cur     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'zycom-order-guard';

        echo '<div class="wrap zy-wrap">';
        echo '<div class="zy-topbar">';
        echo '<div class="zy-topbar-main">';
        echo '<div class="zy-brand-mark" aria-hidden="true">';
        echo '<svg width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M12 2L4 5.5V11.5C4 16.8 7.4 21.6 12 23C16.6 21.6 20 16.8 20 11.5V5.5L12 2Z" fill="#0F766E"/><path d="M9.5 12.2L11.2 13.9L15 10.1" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        echo '</div>';
        echo '<div class="zy-topbar-title">';
        echo '<div class="zy-title-row"><h1>' . esc_html( $title ) . '</h1><span class="zy-brand-tag">' . esc_html( $brand ) . ' &middot; v' . esc_html( ZYCOM_OG_VERSION ) . '</span></div>';
        if ( $subtitle ) {
            echo '<p class="zy-sub">' . esc_html( $subtitle ) . '</p>';
        }
        echo '</div></div>';

        echo '<div class="zy-topbar-status">';
        if ( $has_api ) {
            echo '<span class="zy-status-dot ok">BD Courier Connected</span>';
        } else {
            echo '<a href="' . esc_url( admin_url( 'admin.php?page=zycom-og-settings' ) ) . '" class="zy-status-dot warn">Connect BD Courier API &rarr;</a>';
        }
        echo '</div></div>';

        echo '<nav class="zy-tabs-nav" aria-label="ZYCOM Navigation">';
        $pages = [
            'zycom-order-guard' => [ 'Incomplete Orders', 'dashicons-cart' ],
            'zycom-og-lookup'   => [ 'Phone Lookup', 'dashicons-search' ],
            'zycom-og-fraud'    => [ 'Fraud & Blocklist', 'dashicons-shield' ],
            'zycom-og-settings' => [ 'Settings & Sync', 'dashicons-admin-generic' ],
        ];
        foreach ( $pages as $slug => $meta ) {
            $cls = $cur === $slug ? 'zy-tab-link active' : 'zy-tab-link';
            echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">';
            echo '<span class="dashicons ' . esc_attr( $meta[1] ) . '"></span><span>' . esc_html( $meta[0] ) . '</span></a>';
        }
        echo '</nav>';
    }

    public function render_leads_page() {
        global $wpdb;
        $t_inc = ZYCOM_DB::table_incomplete();
        $t_log = ZYCOM_DB::table_fraud_logs();

        $status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
        $search        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $paged         = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
        $per_page      = 25;
        $offset        = ( $paged - 1 ) * $per_page;

        $where  = [ '1=1' ];
        $params = [];
        if ( $status_filter !== 'all' && in_array( $status_filter, [ 'incomplete', 'contacted', 'recovered', 'converted', 'cancelled' ], true ) ) {
            $where[]  = 'status = %s';
            $params[] = $status_filter;
        }
        if ( $search !== '' ) {
            $like     = '%' . $wpdb->esc_like( $search ) . '%';
            $where[]  = '(customer_name LIKE %s OR phone LIKE %s OR address LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $where_sql = implode( ' AND ', $where );

        $total_items = $params ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t_inc} WHERE {$where_sql}", $params ) ) : (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc}" );
        $q_params    = array_merge( $params, [ $per_page, $offset ] );
        $rows        = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t_inc} WHERE {$where_sql} ORDER BY updated_at DESC LIMIT %d OFFSET %d", $q_params ), ARRAY_A );

        // Status counts for filter bar.
        $status_counts = [
            'all'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc}" ),
            'incomplete' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc} WHERE status = 'incomplete'" ),
            'contacted'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc} WHERE status = 'contacted'" ),
            'recovered'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc} WHERE status = 'recovered'" ),
            'converted'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc} WHERE status = 'converted'" ),
            'cancelled'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_inc} WHERE status = 'cancelled'" ),
        ];

        $cnt_rec = $status_counts['recovered'] + $status_counts['converted'];
        $rec_val = (float) $wpdb->get_var( "SELECT COALESCE(SUM(estimated_total),0) FROM {$t_inc} WHERE status IN ('recovered','converted')" );
        $cnt_blk = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_log} WHERE action_taken = 'blocked'" );

        $this->render_header( 'Incomplete Orders & Recovery', 'Capture abandoned checkouts in real time, verify customer DP%, and convert leads in one click.' );

        echo '<div class="zy-kpis">';
        echo '<div class="zy-kpi"><div class="zy-kpi-top"><span class="zy-kpi-label">Active Leads</span><span class="zy-kpi-ico amber dashicons dashicons-clock"></span></div><strong class="zy-kpi-val">' . $status_counts['incomplete'] . '</strong><span class="zy-kpi-hint">Awaiting follow-up</span></div>';
        echo '<div class="zy-kpi"><div class="zy-kpi-top"><span class="zy-kpi-label">Recovered Orders</span><span class="zy-kpi-ico teal dashicons dashicons-yes-alt"></span></div><strong class="zy-kpi-val">' . $cnt_rec . '</strong><span class="zy-kpi-hint">Auto + manual converts</span></div>';
        echo '<div class="zy-kpi"><div class="zy-kpi-top"><span class="zy-kpi-label">Recovered Revenue</span><span class="zy-kpi-ico blue dashicons dashicons-chart-bar"></span></div><strong class="zy-kpi-val">' . esc_html( ZYCOM_Helpers::format_price( $rec_val ) ) . '</strong><span class="zy-kpi-hint">Saved from abandonment</span></div>';
        echo '<div class="zy-kpi"><div class="zy-kpi-top"><span class="zy-kpi-label">Fraud Blocked</span><span class="zy-kpi-ico red dashicons dashicons-dismiss"></span></div><strong class="zy-kpi-val zy-danger">' . $cnt_blk . '</strong><span class="zy-kpi-hint">VPN, repeat &amp; low DP%</span></div>';
        echo '</div>';

        echo '<div class="zy-panel">';
        echo '<div class="zy-toolbar">';
        echo '<div class="zy-status-pills">';
        $labels = [
            'all'        => 'All',
            'incomplete' => 'Incomplete',
            'contacted'  => 'Contacted',
            'recovered'  => 'Recovered',
            'converted'  => 'Converted',
            'cancelled'  => 'Cancelled',
        ];
        foreach ( $labels as $k => $lbl ) {
            $url = add_query_arg( [ 'page' => 'zycom-order-guard', 'status' => $k, 's' => $search ], admin_url( 'admin.php' ) );
            $cls = $status_filter === $k ? 'zy-filter-pill active' : 'zy-filter-pill';
            echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '">' . esc_html( $lbl ) . ' <span class="zy-count">' . (int) $status_counts[ $k ] . '</span></a>';
        }
        echo '</div>';

        echo '<div class="zy-toolbar-right">';
        echo '<form method="get" class="zy-search-box"><input type="hidden" name="page" value="zycom-order-guard"><input type="hidden" name="status" value="' . esc_attr( $status_filter ) . '">';
        echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Search name, phone, address...">';
        echo '<button type="submit" class="zy-btn zy-btn-ghost">Search</button></form>';
        $export_url = wp_nonce_url( admin_url( 'admin-post.php?action=zycom_io_export_csv' ), 'zycom_io_export_csv' );
        echo '<a href="' . esc_url( $export_url ) . '" class="zy-btn zy-btn-ghost"><span class="dashicons dashicons-download"></span> Export CSV</a>';
        echo '</div></div>';

        $wa_tpl = ZYCOM_Helpers::get_setting( 'whatsapp_template' );
        $brand  = ZYCOM_Helpers::get_setting( 'brand_name', 'ZYCOM' );

        if ( empty( $rows ) ) {
            echo '<div class="zy-empty-state">';
            echo '<div class="zy-empty-icon"><span class="dashicons dashicons-cart"></span></div>';
            echo '<h3>No checkout leads captured yet</h3>';
            echo '<p>When shoppers type their name or phone on your WooCommerce checkout page without completing the order, they will appear here automatically with live DP% scores.</p>';
            echo '</div>';
        } else {
            echo '<div class="zy-table-wrap"><table class="zy-table"><thead><tr>';
            echo '<th>Customer</th><th>Phone &amp; DP%</th><th>Cart Items</th><th>Total</th><th>Status</th><th>Updated</th><th class="zy-th-actions">Actions</th>';
            echo '</tr></thead><tbody>';

            foreach ( $rows as $r ) {
                $items     = json_decode( (string) $r['cart_items'], true ) ?: [];
                $item_strs = [];
                foreach ( $items as $it ) {
                    $item_strs[] = ( $it['name'] ?? 'Item' ) . ' × ' . (int) ( $it['qty'] ?? 1 );
                }
                $wa_phone = preg_replace( '/^0/', '880', ZYCOM_Helpers::normalize_phone( $r['phone'] ) );
                $wa_msg   = str_replace(
                    [ '{name}', '{brand}', '{items}', '{total}' ],
                    [ $r['customer_name'] ?: 'Customer', $brand, implode( ', ', $item_strs ), ZYCOM_Helpers::format_price( $r['estimated_total'] ) ],
                    $wa_tpl
                );
                $wa_url = 'https://wa.me/' . rawurlencode( $wa_phone ) . '?text=' . rawurlencode( $wa_msg );

                echo '<tr data-lead-id="' . (int) $r['id'] . '">';
                echo '<td data-label="Customer"><div class="zy-cell-stack"><strong>' . esc_html( $r['customer_name'] ?: 'Guest' ) . '</strong><span class="zy-cell-sub">' . esc_html( $r['address'] ?: 'No address' ) . '</span><span class="zy-cell-meta">' . esc_html( $r['device_type'] . ' · ' . $r['ip_address'] ) . '</span></div></td>';
                echo '<td data-label="Phone &amp; DP%"><div class="zy-cell-stack"><code class="zy-phone-code">' . esc_html( $r['phone'] ) . '</code>';
                if ( $r['dp_ratio'] !== null ) {
                    $dp  = (float) $r['dp_ratio'];
                    $cls = $dp >= 75 ? 'zy-badge-ok' : ( $dp >= 50 ? 'zy-badge-warn' : 'zy-badge-danger' );
                    echo '<span class="zy-badge ' . esc_attr( $cls ) . '">DP ' . esc_html( $dp . '%' ) . '</span>';
                } else {
                    echo '<button type="button" class="zy-btn zy-btn-xs zy-btn-ghost zy-btn-check-dp" data-phone="' . esc_attr( $r['phone'] ) . '">Check DP%</button>';
                }
                echo '</div></td>';
                echo '<td data-label="Cart Items"><span class="zy-items-txt">' . esc_html( implode( ', ', $item_strs ) ) . '</span></td>';
                echo '<td data-label="Total"><strong class="zy-price">' . esc_html( ZYCOM_Helpers::format_price( $r['estimated_total'] ) ) . '</strong></td>';
                echo '<td data-label="Status"><select class="zy-select zy-lead-status" data-lead-id="' . (int) $r['id'] . '">';
                foreach ( [ 'incomplete', 'contacted', 'recovered', 'converted', 'cancelled' ] as $st ) {
                    echo '<option value="' . esc_attr( $st ) . '" ' . selected( $r['status'], $st, false ) . '>' . esc_html( ucfirst( $st ) ) . '</option>';
                }
                echo '</select></td>';
                echo '<td data-label="Updated"><span class="zy-cell-meta">' . esc_html( $r['updated_at'] ) . '</span></td>';
                echo '<td data-label="Actions" class="zy-actions">';
                if ( $wa_phone ) {
                    echo '<a href="' . esc_url( $wa_url ) . '" target="_blank" class="zy-btn zy-btn-xs zy-btn-wa">WhatsApp</a> ';
                }
                if ( empty( $r['converted_order_id'] ) ) {
                    echo '<button type="button" class="zy-btn zy-btn-xs zy-btn-primary zy-btn-convert" data-lead-id="' . (int) $r['id'] . '">Convert</button> ';
                } else {
                    $conv_order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $r['converted_order_id'] ) : null;
                    $edit_link  = $conv_order ? $conv_order->get_edit_order_url() : admin_url( 'post.php?post=' . (int) $r['converted_order_id'] . '&action=edit' );
                    echo '<a href="' . esc_url( $edit_link ) . '" class="zy-btn zy-btn-xs zy-btn-ghost">Order #' . (int) $r['converted_order_id'] . '</a> ';
                }
                echo '<button type="button" class="zy-btn zy-btn-xs zy-btn-danger-ghost zy-btn-delete" data-lead-id="' . (int) $r['id'] . '" title="Delete">&times;</button>';
                echo '</td></tr>';
            }
            echo '</tbody></table></div>';
        }

        $total_pages = max( 1, (int) ceil( $total_items / $per_page ) );
        if ( $total_pages > 1 ) {
            echo '<div class="zy-pagination">' . wp_kses_post( paginate_links( [
                'base'    => add_query_arg( 'paged', '%#%' ),
                'format'  => '',
                'current' => $paged,
                'total'   => $total_pages,
            ] ) ) . '</div>';
        }
        echo '</div></div>';
    }

    public function render_lookup_page() {
        $this->render_header( 'Phone Lookup', 'Instantly inspect BD Courier parcel history (DP%) alongside your store’s previous WooCommerce orders.' );
        echo '<div class="zy-card">';
        echo '<form id="zy-lookup-form" class="zy-lookup-bar">';
        echo '<input type="tel" id="zy-lookup-phone" placeholder="Enter 11-digit phone (e.g. 017XXXXXXXX)" required>';
        echo '<label class="zy-check-inline"><input type="checkbox" id="zy-lookup-force"> Force live API refresh</label>';
        echo '<button type="submit" class="zy-btn zy-btn-primary">Check History</button>';
        echo '</form>';
        echo '<div id="zy-lookup-result" class="zy-lookup-result"><p class="zy-empty-hint">Enter any Bangladeshi customer mobile number above to view Pathao, Steadfast, RedX &amp; store order history.</p></div>';
        echo '</div></div>';
    }

    public function render_fraud_page() {
        global $wpdb;
        $t_blk = ZYCOM_DB::table_blocklist();
        $t_log = ZYCOM_DB::table_fraud_logs();

        $blocks = $wpdb->get_results( "SELECT * FROM {$t_blk} ORDER BY id DESC LIMIT 100", ARRAY_A );
        $logs   = $wpdb->get_results( "SELECT * FROM {$t_log} ORDER BY id DESC LIMIT 100", ARRAY_A );

        $this->render_header( 'Fraud Detection & Blocklist', 'Manage blocked phone numbers or IP addresses and inspect blocked or OTP-challenged checkout events.' );

        echo '<div class="zy-grid-2">';
        echo '<div class="zy-card"><h2>Block a Phone or IP</h2>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zy-form-stack">';
        wp_nonce_field( 'zycom_og_blocklist_action' );
        echo '<input type="hidden" name="action" value="zycom_og_blocklist_action"><input type="hidden" name="op" value="add">';
        echo '<div class="zy-field"><label>Type</label><select name="block_type"><option value="phone">Phone Number</option><option value="ip">IP Address</option></select></div>';
        echo '<div class="zy-field"><label>Phone or IP</label><input type="text" name="block_value" placeholder="017XXXXXXXX or 1.2.3.4" required></div>';
        echo '<div class="zy-field"><label>Reason</label><input type="text" name="reason" placeholder="Fake order / abusive buyer (optional)"></div>';
        echo '<button type="submit" class="zy-btn zy-btn-primary">Add to Blocklist</button></form>';

        echo '<h3 class="zy-section-sub">Active Blocklist</h3>';
        if ( empty( $blocks ) ) {
            echo '<p class="zy-empty-hint">No blocked phones or IPs yet.</p>';
        } else {
            echo '<div class="zy-table-wrap"><table class="zy-table"><thead><tr><th>Type</th><th>Value</th><th>Reason</th><th>Action</th></tr></thead><tbody>';
            foreach ( $blocks as $b ) {
                $del_url = wp_nonce_url( admin_url( 'admin-post.php?action=zycom_og_blocklist_action&op=delete&id=' . (int) $b['id'] ), 'zycom_og_blocklist_action' );
                echo '<tr><td data-label="Type"><span class="zy-badge zy-badge-muted">' . esc_html( strtoupper( $b['block_type'] ) ) . '</span></td><td data-label="Value"><code>' . esc_html( $b['block_value'] ) . '</code></td><td data-label="Reason">' . esc_html( $b['reason'] ) . '</td><td data-label="Actions"><a href="' . esc_url( $del_url ) . '" class="zy-btn zy-btn-xs zy-btn-ghost">Unblock</a></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</div>';

        echo '<div class="zy-card"><h2>Recent Guard Logs</h2>';
        if ( empty( $logs ) ) {
            echo '<p class="zy-empty-hint">No blocked or OTP-challenged checkout attempts recorded yet.</p>';
        } else {
            echo '<div class="zy-table-wrap"><table class="zy-table"><thead><tr><th>Phone / IP</th><th>Rule</th><th>Action</th><th>Score</th><th>Time</th></tr></thead><tbody>';
            foreach ( $logs as $l ) {
                echo '<tr><td data-label="Phone / IP"><div class="zy-cell-stack"><code>' . esc_html( $l['phone'] ) . '</code><span class="zy-cell-meta">' . esc_html( $l['ip_address'] ) . ( $l['is_vpn'] ? ' · VPN' : '' ) . '</span></div></td>';
                echo '<td data-label="Rule"><div class="zy-cell-stack"><strong>' . esc_html( $l['rule_triggered'] ) . '</strong><span class="zy-cell-sub">' . esc_html( $l['details'] ) . '</span></div></td>';
                echo '<td data-label="Action"><span class="zy-badge zy-badge-danger">' . esc_html( $l['action_taken'] ) . '</span></td>';
                echo '<td data-label="Score"><strong>' . (int) $l['risk_score'] . '</strong></td><td data-label="Time"><span class="zy-cell-meta">' . esc_html( $l['created_at'] ) . '</span></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</div></div></div>';
    }

    public function handle_blocklist_action() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized', 403 );
        }
        check_admin_referer( 'zycom_og_blocklist_action' );
        global $wpdb;
        $t_blk = ZYCOM_DB::table_blocklist();
        $op    = isset( $_REQUEST['op'] ) ? sanitize_key( wp_unslash( $_REQUEST['op'] ) ) : '';

        if ( $op === 'add' ) {
            $type = isset( $_POST['block_type'] ) && $_POST['block_type'] === 'ip' ? 'ip' : 'phone';
            $val  = isset( $_POST['block_value'] ) ? sanitize_text_field( wp_unslash( $_POST['block_value'] ) ) : '';
            if ( $type === 'phone' ) {
                $val = ZYCOM_Helpers::normalize_phone( $val );
            }
            $reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : 'Manual block';
            ZYCOM_Fraud_Guard::instance()->add_to_blocklist( $type, $val, $reason, 'manual', 0 );
        } elseif ( $op === 'delete' && ! empty( $_GET['id'] ) ) {
            $wpdb->delete( $t_blk, [ 'id' => absint( $_GET['id'] ) ], [ '%d' ] );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=zycom-og-fraud' ) );
        exit;
    }

    private function toggle_field( $name, $label, $checked, $hint = '' ) {
        echo '<label class="zy-switch-row">';
        echo '<span class="zy-switch-text"><strong>' . esc_html( $label ) . '</strong>' . ( $hint ? '<small>' . esc_html( $hint ) . '</small>' : '' ) . '</span>';
        echo '<span class="zy-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, 1, false ) . '><span class="zy-slider"></span></span>';
        echo '</label>';
    }

    public function render_settings_page() {
        $s       = ZYCOM_Helpers::get_settings( true );
        $secrets = ZYCOM_Helpers::get_secret_fields();

        $this->render_header( 'Settings & Multi-Site Sync', 'Encrypted with AES-256-GCM. Export/Import JSON to replicate your configuration across all ZYCOM stores.' );
        if ( isset( $_GET['saved'] ) ) {
            echo '<div class="zy-toast ok">Settings saved securely.</div>';
        }

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zy-settings-form">';
        wp_nonce_field( 'zycom_og_save_settings' );
        echo '<input type="hidden" name="action" value="zycom_og_save_settings">';

        $mask = function ( $k ) use ( $s, $secrets ) {
            if ( in_array( $k, $secrets, true ) && ! empty( $s[ $k ] ) ) {
                return '********';
            }
            return $s[ $k ] ?? '';
        };

        echo '<div class="zy-grid-2">';

        // Card 1.
        echo '<div class="zy-card"><h2>1. General &amp; Incomplete Orders</h2>';
        echo '<div class="zy-field"><label>Brand / Page Name</label><input type="text" name="s[brand_name]" value="' . esc_attr( $s['brand_name'] ) . '"></div>';
        $this->toggle_field( 's[incomplete_enabled]', 'Real-Time Checkout Lead Capture', $s['incomplete_enabled'], 'Saves abandoned checkouts automatically on Classic & Block Checkout.' );
        echo '<div class="zy-field"><label>WhatsApp Follow-up Template</label><textarea name="s[whatsapp_template]" rows="3">' . esc_textarea( $s['whatsapp_template'] ) . '</textarea><small class="zy-hint">Variables: {name}, {brand}, {items}, {total}</small></div>';
        echo '<div class="zy-field"><label>ZYCOM Central Sync Webhook URL (Optional)</label><input type="url" name="s[zycom_sync_webhook_url]" value="' . esc_attr( $s['zycom_sync_webhook_url'] ) . '" placeholder="https://..."></div>';
        echo '<div class="zy-field"><label>ZYCOM Sync Secret</label><input type="password" name="s[zycom_sync_secret]" value="' . esc_attr( $mask( 'zycom_sync_secret' ) ) . '"></div>';
        $this->toggle_field( 's[delete_data_on_uninstall]', 'Delete Plugin Data on Uninstall', $s['delete_data_on_uninstall'], 'Removes custom tables and settings when the plugin is deleted.' );
        echo '</div>';

        // Card 2.
        echo '<div class="zy-card"><h2>2. BD Courier API &amp; Smart DP% Filter</h2>';
        echo '<div class="zy-field"><label>BD Courier API Key (Bearer Token)</label><input type="password" name="s[bdcourier_api_key]" value="' . esc_attr( $mask( 'bdcourier_api_key' ) ) . '" placeholder="Paste API key from bdcourier.com"></div>';
        echo '<div class="zy-field-row">';
        echo '<div class="zy-field"><label>Cache (Hours)</label><input type="number" name="s[bdcourier_cache_hours]" value="' . (int) $s['bdcourier_cache_hours'] . '" min="1" max="168"></div>';
        echo '<div class="zy-field"><label>Min DP% Allowed</label><input type="number" name="s[min_dp_percent]" value="' . (int) $s['min_dp_percent'] . '" min="0" max="100"></div>';
        echo '<div class="zy-field"><label>Min Parcels</label><input type="number" name="s[min_parcels_for_filter]" value="' . (int) $s['min_parcels_for_filter'] . '" min="1" max="50"></div>';
        echo '</div>';
        $this->toggle_field( 's[smart_filter_enabled]', 'Enable Smart DP% Order Filter', $s['smart_filter_enabled'], 'Blocks or requires OTP when customer DP% is below threshold.' );
        echo '<div class="zy-field"><label>Action When Below DP%</label><select name="s[low_dp_action]"><option value="otp" ' . selected( $s['low_dp_action'], 'otp', false ) . '>Require SMS OTP Verification</option><option value="block" ' . selected( $s['low_dp_action'], 'block', false ) . '>Block Checkout Immediately</option></select></div>';
        echo '<div class="zy-field"><label>Low DP% Block Message</label><textarea name="s[low_dp_block_message]" rows="2">' . esc_textarea( $s['low_dp_block_message'] ) . '</textarea></div>';
        echo '</div>';

        // Card 3.
        echo '<div class="zy-card"><h2>3. VPN, Repeat Blocker, Fraud &amp; OTP SMS</h2>';
        $this->toggle_field( 's[enforce_bd_phone]', 'Enforce 11-Digit BD Phone (013–019)', $s['enforce_bd_phone'] );
        $this->toggle_field( 's[vpn_block_enabled]', 'Enable VPN / Proxy Blocker', $s['vpn_block_enabled'] );
        echo '<div class="zy-field-row">';
        echo '<div class="zy-field"><label>VPN Action</label><select name="s[vpn_action]"><option value="block" ' . selected( $s['vpn_action'], 'block', false ) . '>Block Checkout</option><option value="flag" ' . selected( $s['vpn_action'], 'flag', false ) . '>Flag Only (Add Risk Score)</option></select></div>';
        echo '<div class="zy-field"><label>VPN Detection Provider</label><select name="s[vpn_api_provider]"><option value="none" ' . selected( $s['vpn_api_provider'], 'none', false ) . '>Built-in Headers (Free)</option><option value="ipapi" ' . selected( $s['vpn_api_provider'], 'ipapi', false ) . '>ip-api.com (Free Tier)</option><option value="proxycheck" ' . selected( $s['vpn_api_provider'], 'proxycheck', false ) . '>proxycheck.io (Key)</option></select></div>';
        echo '<div class="zy-field"><label>VPN API Key</label><input type="password" name="s[vpn_api_key]" value="' . esc_attr( $mask( 'vpn_api_key' ) ) . '"></div>';
        echo '</div>';
        echo '<div class="zy-field"><label>VPN Block Message</label><textarea name="s[vpn_block_message]" rows="2">' . esc_textarea( $s['vpn_block_message'] ) . '</textarea></div>';
        $this->toggle_field( 's[repeat_block_enabled]', 'Enable Repeat Order Blocker', $s['repeat_block_enabled'] );
        echo '<div class="zy-field-row">';
        echo '<div class="zy-field"><label>Cooldown (Minutes)</label><input type="number" name="s[repeat_cooldown_minutes]" value="' . (int) $s['repeat_cooldown_minutes'] . '" min="0"></div>';
        echo '<div class="zy-field"><label>Max Active Orders</label><input type="number" name="s[repeat_max_active_orders]" value="' . (int) $s['repeat_max_active_orders'] . '" min="1"></div>';
        echo '<div class="zy-field"><label>Auto-Block Score</label><input type="number" name="s[fraud_risk_threshold]" value="' . (int) $s['fraud_risk_threshold'] . '" min="30" max="100"></div>';
        echo '</div>';
        echo '<div class="zy-field"><label>Repeat Order Block Message</label><textarea name="s[repeat_block_message]" rows="2">' . esc_textarea( $s['repeat_block_message'] ) . '</textarea></div>';
        $this->toggle_field( 's[auto_fraud_block]', 'Auto-Block High-Risk Users', $s['auto_fraud_block'] );
        echo '<h3 class="zy-section-sub">OTP SMS Gateway</h3>';
        echo '<div class="zy-field-row">';
        echo '<div class="zy-field"><label>SMS Provider</label><select name="s[sms_provider]"><option value="bulksmsbd" ' . selected( $s['sms_provider'], 'bulksmsbd', false ) . '>BulkSMSBD</option><option value="greenweb" ' . selected( $s['sms_provider'], 'greenweb', false ) . '>GreenWeb BD</option><option value="custom" ' . selected( $s['sms_provider'], 'custom', false ) . '>Custom HTTP URL</option></select></div>';
        echo '<div class="zy-field"><label>Sender ID</label><input type="text" name="s[sms_sender_id]" value="' . esc_attr( $s['sms_sender_id'] ) . '"></div>';
        echo '</div>';
        echo '<div class="zy-field"><label>SMS API Key / Token</label><input type="password" name="s[sms_api_key]" value="' . esc_attr( $mask( 'sms_api_key' ) ) . '"></div>';
        echo '<div class="zy-field"><label>Custom SMS URL</label><input type="url" name="s[sms_api_url]" value="' . esc_attr( $s['sms_api_url'] ) . '" placeholder="https://...?phone={phone}&msg={message}"></div>';
        echo '<div class="zy-field"><label>SMS OTP Template</label><input type="text" name="s[sms_template]" value="' . esc_attr( $s['sms_template'] ) . '"><small class="zy-hint">Variables: {brand}, {otp}</small></div>';
        echo '</div>';

        // Card 4.
        echo '<div class="zy-card"><h2>4. Steadfast &amp; Pathao Courier Entry</h2>';
        $this->toggle_field( 's[steadfast_enabled]', 'Enable Steadfast Courier', $s['steadfast_enabled'] );
        echo '<div class="zy-field-row">';
        echo '<div class="zy-field"><label>Steadfast API Key</label><input type="password" name="s[steadfast_api_key]" value="' . esc_attr( $mask( 'steadfast_api_key' ) ) . '"></div>';
        echo '<div class="zy-field"><label>Steadfast Secret Key</label><input type="password" name="s[steadfast_secret_key]" value="' . esc_attr( $mask( 'steadfast_secret_key' ) ) . '"></div>';
        echo '</div>';
        echo '<div class="zy-field"><label>Steadfast Webhook Bearer Secret</label><input type="password" name="s[steadfast_webhook_secret]" value="' . esc_attr( $mask( 'steadfast_webhook_secret' ) ) . '"></div>';
        $sf_hook = rest_url( 'zycom/v1/webhook/steadfast' );
        echo '<div class="zy-webhook-box"><span>Webhook URL:</span><code>' . esc_html( $sf_hook ) . '</code><button type="button" class="zy-btn zy-btn-xs zy-btn-ghost zy-copy-btn" data-copy="' . esc_attr( $sf_hook ) . '">Copy</button></div>';

        echo '<h3 class="zy-section-sub">Pathao Courier</h3>';
        $this->toggle_field( 's[pathao_enabled]', 'Enable Pathao Courier', $s['pathao_enabled'] );
        $this->toggle_field( 's[pathao_sandbox]', 'Pathao Sandbox Mode', $s['pathao_sandbox'] );
        echo '<div class="zy-field-row">';
        echo '<div class="zy-field"><label>Client ID</label><input type="password" name="s[pathao_client_id]" value="' . esc_attr( $mask( 'pathao_client_id' ) ) . '"></div>';
        echo '<div class="zy-field"><label>Client Secret</label><input type="password" name="s[pathao_client_secret]" value="' . esc_attr( $mask( 'pathao_client_secret' ) ) . '"></div>';
        echo '</div>';
        echo '<div class="zy-field-row">';
        echo '<div class="zy-field"><label>Username (Email)</label><input type="text" name="s[pathao_username]" value="' . esc_attr( $s['pathao_username'] ) . '"></div>';
        echo '<div class="zy-field"><label>Password</label><input type="password" name="s[pathao_password]" value="' . esc_attr( $mask( 'pathao_password' ) ) . '"></div>';
        echo '<div class="zy-field"><label>Store ID</label><input type="text" name="s[pathao_store_id]" value="' . esc_attr( $s['pathao_store_id'] ) . '"></div>';
        echo '</div>';
        echo '<div class="zy-field"><label>Pathao Webhook Signature Secret</label><input type="password" name="s[pathao_webhook_secret]" value="' . esc_attr( $mask( 'pathao_webhook_secret' ) ) . '"></div>';
        $pt_hook = rest_url( 'zycom/v1/webhook/pathao' );
        echo '<div class="zy-webhook-box"><span>Webhook URL:</span><code>' . esc_html( $pt_hook ) . '</code><button type="button" class="zy-btn zy-btn-xs zy-btn-ghost zy-copy-btn" data-copy="' . esc_attr( $pt_hook ) . '">Copy</button></div>';
        echo '</div>';

        echo '</div>'; // grid
        echo '<div class="zy-save-bar"><button type="submit" class="zy-btn zy-btn-primary zy-btn-lg">Save All Settings</button></div>';
        echo '</form>';

        echo '<div class="zy-card"><h2>Multi-Site Settings Sync (JSON Export / Import)</h2>';
        echo '<div class="zy-sync-row">';
        $exp_url = wp_nonce_url( admin_url( 'admin-post.php?action=zycom_og_export_settings' ), 'zycom_og_export_settings' );
        echo '<a href="' . esc_url( $exp_url ) . '" class="zy-btn zy-btn-ghost"><span class="dashicons dashicons-upload"></span> Export Settings JSON</a>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="zy-import-form">';
        wp_nonce_field( 'zycom_og_import_settings' );
        echo '<input type="hidden" name="action" value="zycom_og_import_settings">';
        echo '<input type="file" name="settings_file" accept=".json" required>';
        echo '<button type="submit" class="zy-btn zy-btn-ghost">Import JSON</button></form></div></div></div>';
    }

    public function handle_save_settings() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized', 403 );
        }
        check_admin_referer( 'zycom_og_save_settings' );
        $posted = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : [];
        foreach ( [ 'incomplete_enabled', 'smart_filter_enabled', 'enforce_bd_phone', 'vpn_block_enabled', 'repeat_block_enabled', 'auto_fraud_block', 'steadfast_enabled', 'pathao_enabled', 'pathao_sandbox', 'delete_data_on_uninstall' ] as $cb ) {
            $posted[ $cb ] = ! empty( $posted[ $cb ] ) ? 1 : 0;
        }
        ZYCOM_Helpers::save_settings( $posted );
        wp_safe_redirect( admin_url( 'admin.php?page=zycom-og-settings&saved=1' ) );
        exit;
    }

    public function handle_export_settings() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized', 403 );
        }
        check_admin_referer( 'zycom_og_export_settings' );
        $s = ZYCOM_Helpers::get_settings( false );
        foreach ( ZYCOM_Helpers::get_secret_fields() as $sf ) {
            unset( $s[ $sf ] );
        }
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="zycom-og-settings.json"' );
        echo wp_json_encode( $s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        exit;
    }

    public function handle_import_settings() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Unauthorized', 403 );
        }
        check_admin_referer( 'zycom_og_import_settings' );
        if ( ! empty( $_FILES['settings_file']['tmp_name'] ) ) {
            $raw  = file_get_contents( $_FILES['settings_file']['tmp_name'] );
            $data = json_decode( (string) $raw, true );
            if ( is_array( $data ) ) {
                ZYCOM_Helpers::save_settings( $data );
            }
        }
        wp_safe_redirect( admin_url( 'admin.php?page=zycom-og-settings&saved=1' ) );
        exit;
    }
}
