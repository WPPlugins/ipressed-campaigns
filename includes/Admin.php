<?php
namespace IPressed\Campaigns;
defined( 'ABSPATH' ) || exit;

final class Admin {
    public function hooks(): void {
        add_action( 'admin_menu', array( $this, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'wp_ajax_ipressed_campaigns', array( $this, 'ajax' ) );
        add_action( 'admin_post_ipressed_campaigns', array( $this, 'action' ) );
    }
    private function guard( bool $settings = false ): void {
        if ( ! current_user_can( $settings ? 'manage_options' : CAPABILITY ) ) { wp_die( esc_html__( 'You do not have permission to manage campaigns.', 'ipressed-campaigns' ), '', array( 'response' => 403 ) ); }
    }
    public function menu(): void {
        add_menu_page( __( 'iPressed Campaigns', 'ipressed-campaigns' ), __( 'iPressed Campaigns', 'ipressed-campaigns' ), CAPABILITY, 'ipressed-campaigns', array( $this, 'generator' ), 'dashicons-megaphone', 58 );
        add_submenu_page( 'ipressed-campaigns', __( 'Generate Link', 'ipressed-campaigns' ), __( 'Generate Link', 'ipressed-campaigns' ), CAPABILITY, 'ipressed-campaigns', array( $this, 'generator' ) );
        add_submenu_page( 'ipressed-campaigns', __( 'Saved Campaigns', 'ipressed-campaigns' ), __( 'Saved Campaigns', 'ipressed-campaigns' ), CAPABILITY, 'ipressed-campaigns-saved', array( $this, 'saved' ) );
        add_submenu_page( 'ipressed-campaigns', __( 'Settings', 'ipressed-campaigns' ), __( 'Settings', 'ipressed-campaigns' ), 'manage_options', 'ipressed-campaigns-settings', array( $this, 'settings' ) );
    }
    public function assets( string $hook ): void {
        if ( ! in_array( $hook, array( 'toplevel_page_ipressed-campaigns', 'campaigns_page_ipressed-campaigns-saved', 'campaigns_page_ipressed-campaigns-settings' ), true ) && ! str_contains( $hook, '_page_ipressed-campaigns' ) ) { return; }
        wp_enqueue_style( 'ipressed-campaigns', plugins_url( 'assets/admin.css', FILE ), array(), VERSION );
        wp_enqueue_script( 'ipressed-qr', plugins_url( 'assets/vendor/qrcode.js', FILE ), array(), VERSION, true );
        wp_enqueue_script( 'ipressed-campaigns', plugins_url( 'assets/admin.js', FILE ), array( 'ipressed-qr' ), VERSION, true );
        wp_localize_script( 'ipressed-campaigns', 'iPressedCampaigns', array(
            'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'ipressed_campaigns' ), 'qrSize' => Settings::get()['qr_size'], 'options' => Url::options(), 'promotions' => Url::promotions(),
            'text' => array( 'error' => __( 'The request could not be completed. Please try again.', 'ipressed-campaigns' ), 'copied' => __( 'Link copied.', 'ipressed-campaigns' ), 'copyFailed' => __( 'Select and copy the link manually.', 'ipressed-campaigns' ), 'saved' => __( 'Campaign saved.', 'ipressed-campaigns' ), 'saving' => __( 'Saving…', 'ipressed-campaigns' ), 'save' => __( 'Save campaign', 'ipressed-campaigns' ), 'update' => __( 'Save changes', 'ipressed-campaigns' ), 'working' => __( 'Working…', 'ipressed-campaigns' ), 'delete' => __( 'Delete this campaign and its click history? This cannot be undone.', 'ipressed-campaigns' ), 'choose' => __( 'Select a destination', 'ipressed-campaigns' ), 'noResults' => __( 'No published pages, posts or products found.', 'ipressed-campaigns' ), 'qrError' => __( 'This URL is too long for a QR code. Save it with a branded short link and try again.', 'ipressed-campaigns' ), 'qr' => __( 'Download QR code', 'ipressed-campaigns' ), 'stale' => __( 'Your form has changed. Generate the link again before saving.', 'ipressed-campaigns' ), 'active' => __( 'Saved and enabled. This short link is ready to share.', 'ipressed-campaigns' ), 'disabled' => __( 'This short link is disabled. Enable it before sharing or printing.', 'ipressed-campaigns' ), 'unsaved' => __( 'Save this campaign before using the short URL or printing its QR code.', 'ipressed-campaigns' ) ),
        ) );
    }
    /** Read only known POST fields; sanitise each value before it leaves the request boundary. */
    // Nonces are checked by ajax() and action() before this private reader is called.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    private function post_input(): array {
        $result = array();
        $fields = array( 'operation', 'id', 'search', 's', 'name', 'destination', 'channel', 'promotion', 'content', 'notes', 'slug', 'enabled', 'prefix', 'tracking', 'separator', 'qr_size', 'retention', 'uninstall', 'usage_reporting', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' );
        foreach ( $fields as $field ) {
            if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) { continue; }
            if ( $field === 'destination' ) {
                $result[ $field ] = esc_url_raw( wp_unslash( $_POST[ $field ] ), array( 'http', 'https' ) );
            } elseif ( $field === 'notes' ) {
                $result[ $field ] = sanitize_textarea_field( wp_unslash( $_POST[ $field ] ) );
            } elseif ( in_array( $field, array( 'operation', 'channel', 'promotion' ), true ) ) {
                $result[ $field ] = sanitize_key( wp_unslash( $_POST[ $field ] ) );
            } else {
                $result[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
            }
        }
        return $result;
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    private function result( array $row ): array {
        $utm = json_decode( $row['utm'], true ) ?: array();
        return array( 'id' => (int) ( $row['id'] ?? 0 ), 'tracking' => Url::generate( $row['destination'], $utm ), 'short' => $row['slug'] ? Url::short( $row['slug'] ) : '', 'enabled' => (bool) $row['enabled'], 'campaign' => $row['campaign_key'] );
    }
    public function ajax(): void {
        $this->guard();
        check_ajax_referer( 'ipressed_campaigns', 'nonce' );
        if ( ( ( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) !== 'POST' ) { wp_send_json_error( array( 'message' => __( 'Use a POST request.', 'ipressed-campaigns' ) ), 405 ); }
        $input = $this->post_input();
        $op = $input['operation'] ?? '';
        $store = new Store();
        if ( $op === 'search' ) {
            $query = new \WP_Query( array( 'post_type' => post_type_exists( 'product' ) ? array( 'page', 'post', 'product' ) : array( 'page', 'post' ), 'post_status' => 'publish', 's' => sanitize_text_field( substr( $input['search'] ?? '', 0, 120 ) ), 'posts_per_page' => 20, 'no_found_rows' => true, 'has_password' => false ) );
            $items = array();
            foreach ( $query->posts as $post ) {
                $url = get_permalink( $post );
                if ( current_user_can( 'read_post', $post->ID ) && ! is_wp_error( Url::destination( $url ) ) ) { $items[] = array( 'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) . ' (' . $post->post_type . ')', 'url' => $url ); }
            }
            wp_send_json_success( $items );
        }
        if ( $op === 'suggest' ) { wp_send_json_success( array( 'slug' => $store->suggest( ( $input['name'] ?? '' ) . '-' . ( $input['channel'] ?? '' ) ) ) ); }
        if ( ! in_array( $op, array( 'preview', 'save' ), true ) ) { wp_send_json_error( array( 'message' => __( 'Unknown operation.', 'ipressed-campaigns' ) ), 400 ); }
        $data = Url::prepare( $input );
        if ( is_wp_error( $data ) ) { wp_send_json_error( array( 'message' => $data->get_error_message() ), 400 ); }
        $id = absint( $input['id'] ?? 0 );
        if ( $id && ! $store->get( $id ) ) { wp_send_json_error( array( 'message' => __( 'This campaign no longer exists.', 'ipressed-campaigns' ) ), 404 ); }
        if ( $data['slug'] ) {
            $other = $store->by_slug( $data['slug'] );
            if ( ( $other && (int) $other['id'] !== $id ) || $store->collision( $data['slug'] ) ) { wp_send_json_error( array( 'message' => __( 'That slug is already in use. Choose another or use Suggest.', 'ipressed-campaigns' ) ), 409 ); }
        }
        if ( $op === 'save' ) {
            $saved = $store->save( $data, $id );
            if ( is_wp_error( $saved ) ) { wp_send_json_error( array( 'message' => $saved->get_error_message() ), 409 ); }
            $data['id'] = $saved;
        } else { $data['id'] = $id; }
        wp_send_json_success( $this->result( $data ) );
    }
    public function action(): void {
        $this->guard();
        check_admin_referer( 'ipressed_campaigns' );
        if ( ( ( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) !== 'POST' ) { wp_die( esc_html__( 'Use a POST request.', 'ipressed-campaigns' ), '', array( 'response' => 405 ) ); }
        $input = $this->post_input();
        $op = $input['operation'] ?? '';
        if ( $op === 'export' ) { $this->export( $input ); exit; }
        $store = new Store();
        if ( $op === 'settings' ) {
            $this->guard( true );
            $data = Settings::validate( $input );
            if ( is_wp_error( $data ) ) { wp_die( esc_html( $data->get_error_message() ), '', array( 'back_link' => true, 'response' => 400 ) ); }
            update_option( 'ipressed_campaigns_settings', $data, false );
            Usage::consent( ! empty( $input['usage_reporting'] ) );
            $store->prune();
            wp_safe_redirect( admin_url( 'admin.php?page=ipressed-campaigns-settings&saved=1' ) ); exit;
        }
        $id = absint( $input['id'] ?? 0 );
        $row = $store->get( $id );
        if ( ! $row ) { wp_die( esc_html__( 'Campaign not found.', 'ipressed-campaigns' ), '', array( 'response' => 404 ) ); }
        if ( $op === 'delete' ) { $store->delete( $id ); }
        elseif ( $op === 'toggle' ) { $store->toggle( $id ); }
        elseif ( $op === 'duplicate' ) {
            unset( $row['id'], $row['created_at'], $row['updated_at'], $row['total_clicks'] );
            if ( $row['slug'] ) { $row['slug'] = $store->suggest( $row['slug'] ); }
            $saved = $store->save( $row );
            if ( is_wp_error( $saved ) ) { wp_die( esc_html( $saved->get_error_message() ), '', array( 'response' => 400 ) ); }
            wp_safe_redirect( admin_url( 'admin.php?page=ipressed-campaigns&edit=' . $saved . '&duplicated=1' ) ); exit;
        } else { wp_die( esc_html__( 'Unknown operation.', 'ipressed-campaigns' ), '', array( 'response' => 400 ) ); }
        wp_safe_redirect( admin_url( 'admin.php?page=ipressed-campaigns-saved&saved=1' ) ); exit;
    }
    private function export( array $input ): void {
        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="ipressed-campaigns-' . current_datetime()->format( 'Y-m-d' ) . '.csv"' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, array( 'ID', 'Campaign', 'Campaign identifier', 'Channel', 'Promotion', 'Destination', 'Content', 'Notes', 'Tracking URL', 'Short URL', 'Status', 'Redirect clicks', 'Created UTC' ), ',', '"', '' );
        $store = new Store();
        $page = 1;
        do {
            $rows = $store->listing( sanitize_text_field( $input['s'] ?? '' ), sanitize_key( $input['channel'] ?? '' ), $page++, 250 );
            foreach ( $rows as $row ) {
                $result = $this->result( $row );
                $values = array( $row['id'], $row['name'], $row['campaign_key'], $row['channel'], $row['promotion'], $row['destination'], $row['content'], $row['notes'], $result['tracking'], $result['short'], $row['slug'] ? ( $row['enabled'] ? 'enabled' : 'disabled' ) : 'direct', $row['total_clicks'], $row['created_at'] );
                // Neutralise spreadsheet formulas, including those behind whitespace/control characters.
                $values = array_map( static fn( $value ) => preg_match( '/^[\s\x00-\x20]*[=+@-]/u', (string) $value ) ? "'" . $value : $value, $values );
                fputcsv( $out, $values, ',', '"', '' );
            }
        } while ( count( $rows ) === 250 );
        // php://output is a response stream, not a filesystem file.
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    }
    private function header( string $title ): void {
        echo '<div class="wrap ipc"><h1>' . esc_html( $title ) . '</h1><p class="description">' . esc_html__( 'iPressed Campaigns · Developed by iPressed: Web', 'ipressed-campaigns' ) . '</p>';
        echo '<div class="ipc-brand"><img src="' . esc_url( plugins_url( 'assets/ipressed.svg', FILE ) ) . '" alt="iPressed" width="133" height="38"><div><strong>' . esc_html__( 'By iPressed Web', 'ipressed-campaigns' ) . '</strong><p><a href="https://web.ipressed.co.uk/campaigns/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'User guide & support', 'ipressed-campaigns' ) . '</a> · <a href="https://web.ipressed.co.uk/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Website design & hosting', 'ipressed-campaigns' ) . '</a></p></div></div>';
        // Read-only display/filter input; all mutations use separate capability and nonce checks.
        if ( isset( $_GET['saved'] ) ) { echo '<div class="notice notice-success"><p>' . esc_html__( 'Changes saved.', 'ipressed-campaigns' ) . '</p></div>'; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        // Read-only display/filter input; all mutations use separate capability and nonce checks.
        if ( isset( $_GET['duplicated'] ) ) { echo '<div class="notice notice-info"><p>' . esc_html__( 'A separate copy has been saved. Adjust its channel or design below. It shares the original campaign identifier; its clicks start at zero.', 'ipressed-campaigns' ) . '</p></div>'; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        echo '<div id="ipc-message" role="status" aria-live="polite"></div>';
    }
    private function field( string $label, string $name, string $value, string $help = '', string $type = 'text', bool $required = false ): void {
        echo '<div class="ipc-field"><label for="ipc-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label><input class="regular-text" type="' . esc_attr( $type ) . '" id="ipc-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $required ? ' required' : '' ) . ( $help !== '' ? ' aria-describedby="ipc-help-' . esc_attr( $name ) . '"' : '' ) . '>';
        if ( $help ) { echo '<p id="ipc-help-' . esc_attr( $name ) . '" class="description">' . esc_html( $help ) . '</p>'; }
        echo '</div>';
    }
    public function generator(): void {
        $this->guard();
        // Read-only display/filter input; all mutations use separate capability and nonce checks.
        $id = isset( $_GET['edit'] ) && is_scalar( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $row = $id ? ( new Store() )->get( $id ) : null;
        if ( $id && ! $row ) { wp_die( esc_html__( 'Campaign not found.', 'ipressed-campaigns' ), '', array( 'response' => 404 ) ); }
        $values = wp_parse_args( $row ?? array(), array( 'id' => 0, 'name' => '', 'destination' => Settings::get()['destination'], 'channel' => 'facebook', 'promotion' => 'organic', 'content' => '', 'notes' => '', 'slug' => '', 'enabled' => 1, 'overrides' => '{}' ) );
        $this->header( $id ? __( 'Edit campaign link', 'ipressed-campaigns' ) : __( 'Generate a tracking link', 'ipressed-campaigns' ) );
        echo '<p>' . esc_html__( 'Choose where visitors should land and how you will share the link. Use the same campaign name for all channels in one promotion.', 'ipressed-campaigns' ) . '</p><div class="ipc-layout"><form id="ipc-generator" class="ipc-card"><input type="hidden" name="id" value="' . esc_attr( (string) $values['id'] ) . '">';
        $this->field( __( 'Search website content', 'ipressed-campaigns' ), 'search', '', __( 'Search published pages, posts and WooCommerce products, then choose a result. You can also enter a website URL below.', 'ipressed-campaigns' ) );
        echo '<button class="button" type="button" id="ipc-find">' . esc_html__( 'Find destination', 'ipressed-campaigns' ) . '</button><p id="ipc-search-status" role="status"></p><label class="screen-reader-text" for="ipc-results">' . esc_html__( 'Search results', 'ipressed-campaigns' ) . '</label><select id="ipc-results" hidden></select>';
        $this->field( __( 'Destination page', 'ipressed-campaigns' ), 'destination', $values['destination'], __( 'A full URL on this website. Existing query parameters and page anchors are kept.', 'ipressed-campaigns' ), 'url', true );
        $this->field( __( 'Campaign name', 'ipressed-campaigns' ), 'name', $values['name'], __( 'For example: December Open Day. Matching names group your tracking links together in analytics.', 'ipressed-campaigns' ), 'text', true );
        echo '<div class="ipc-columns"><div class="ipc-field"><label for="ipc-channel">' . esc_html__( 'Marketing channel', 'ipressed-campaigns' ) . '</label><select id="ipc-channel" name="channel">';
        foreach ( Url::channels() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '"' . selected( $values['channel'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
        echo '</select></div><div class="ipc-field"><label for="ipc-promotion">' . esc_html__( 'Promotion type', 'ipressed-campaigns' ) . '</label><select id="ipc-promotion" name="promotion">';
        foreach ( Url::options()[ $values['channel'] ] as $key ) { echo '<option value="' . esc_attr( $key ) . '"' . selected( $values['promotion'], $key, false ) . '>' . esc_html( Url::promotions()[ $key ] ) . '</option>'; }
        echo '</select></div></div>';
        $this->field( __( 'Content description (optional)', 'ipressed-campaigns' ), 'content', $values['content'], __( 'For example: blue poster or morning video. Use this to compare designs within a campaign.', 'ipressed-campaigns' ) );
        echo '<div class="ipc-field"><label for="ipc-notes">' . esc_html__( 'Campaign notes (optional)', 'ipressed-campaigns' ) . '</label><textarea id="ipc-notes" name="notes" rows="3" maxlength="10000">' . esc_textarea( $values['notes'] ) . '</textarea><p class="description">' . esc_html__( 'Internal notes. These are never included in your link or QR code.', 'ipressed-campaigns' ) . '</p></div>';
        echo '<fieldset class="ipc-short"><legend>' . esc_html__( 'Optional branded short link', 'ipressed-campaigns' ) . '</legend><p class="description">' . esc_html__( 'Leave the slug empty for a direct tracking link. A short link starts working after you save the campaign.', 'ipressed-campaigns' ) . '</p>';
        $this->field( __( 'Short-link slug', 'ipressed-campaigns' ), 'slug', (string) $values['slug'], __( 'For example: december-facebook. Keep this unchanged when editing a published link.', 'ipressed-campaigns' ) );
        echo '<button type="button" class="button" id="ipc-suggest">' . esc_html__( 'Suggest a unique slug', 'ipressed-campaigns' ) . '</button><p><label><input type="checkbox" name="enabled" value="1"' . checked( (int) $values['enabled'], 1, false ) . '> ' . esc_html__( 'Enable branded short link', 'ipressed-campaigns' ) . '</label></p></fieldset><details class="ipc-advanced"><summary>' . esc_html__( 'Advanced options', 'ipressed-campaigns' ) . '</summary><p>' . esc_html__( 'Values are assigned automatically. Enter an override only if you need a specific analytics value. Leave blank to use the automatic value.', 'ipressed-campaigns' ) . '</p>';
        $overrides = json_decode( $values['overrides'], true ) ?: array();
        foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' ) as $key ) { $this->field( $key, $key, $overrides[ $key ] ?? '' ); }
        echo '</details><p><button type="submit" class="button button-primary button-hero">' . esc_html__( 'Generate Tracking Link', 'ipressed-campaigns' ) . '</button></p><noscript><p>' . esc_html__( 'Enable JavaScript to generate, save and download campaign links.', 'ipressed-campaigns' ) . '</p></noscript></form><aside><section id="ipc-output" class="ipc-card" hidden><h2>' . esc_html__( 'Your tracking link', 'ipressed-campaigns' ) . '</h2><label for="ipc-tracking">' . esc_html__( 'Complete tracking URL', 'ipressed-campaigns' ) . '</label><textarea id="ipc-tracking" rows="5" readonly></textarea><p><button type="button" class="button" id="ipc-copy">' . esc_html__( 'Copy link', 'ipressed-campaigns' ) . '</button> <a class="button" id="ipc-open" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open link', 'ipressed-campaigns' ) . '</a></p><p id="ipc-identifier"></p><div id="ipc-short-output" hidden><label for="ipc-short-url">' . esc_html__( 'Branded short URL', 'ipressed-campaigns' ) . '</label><textarea id="ipc-short-url" rows="3" readonly></textarea><p id="ipc-short-notice"></p><button type="button" class="button" id="ipc-copy-short">' . esc_html__( 'Copy short link', 'ipressed-campaigns' ) . '</button></div><p><button type="button" class="button button-primary" id="ipc-save">' . esc_html__( 'Save campaign', 'ipressed-campaigns' ) . '</button></p><div id="ipc-qr"></div><p><a class="button" id="ipc-png" download="campaign-qr.png" hidden>PNG</a> <a class="button" id="ipc-svg" download="campaign-qr.svg" hidden>SVG</a></p><p class="description">' . esc_html__( 'QR codes use the short URL when present. Save and enable the short link before printing. Test a scan before a print run.', 'ipressed-campaigns' ) . '</p></section>';
        $this->help();
        echo '</aside></div>';
        if ( $row ) { $this->statistics( $row ); }
        echo '</div>';
    }
    private function statistics( array $row ): void {
        $store = new Store();
        $stats = $store->stats( (int) $row['id'] );
        echo '<section class="ipc-card"><h2>' . esc_html__( 'Redirect clicks', 'ipressed-campaigns' ) . '</h2><div class="ipc-stats">';
        $labels = array( 'total' => __( 'Total', 'ipressed-campaigns' ), 'today' => __( 'Today', 'ipressed-campaigns' ), 'week' => __( 'Last 7 days', 'ipressed-campaigns' ), 'month' => __( 'Last 30 days', 'ipressed-campaigns' ) );
        foreach ( $labels as $key => $label ) { echo '<div><strong>' . esc_html( number_format_i18n( $stats[ $key ] ) ) . '</strong><span>' . esc_html( $label ) . '</span></div>'; }
        echo '</div><p>' . esc_html__( 'Redirect clicks are not necessarily unique visitors. Direct tracking links are measured by your analytics platform. No IP addresses, cookies or browser fingerprints are stored by this plugin.', 'ipressed-campaigns' ) . '</p><p class="description">' . esc_html__( 'Daily totals use the website timezone and the configured retention period. Lifetime totals are kept until the campaign is deleted. Shorter retention can make the 7-day or 30-day totals incomplete.', 'ipressed-campaigns' ) . '</p><details><summary>' . esc_html__( 'Daily click history', 'ipressed-campaigns' ) . '</summary><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Date', 'ipressed-campaigns' ) . '</th><th scope="col">' . esc_html__( 'Clicks', 'ipressed-campaigns' ) . '</th></tr></thead><tbody>';
        $history = $store->history( (int) $row['id'] );
        foreach ( $history as $day ) { echo '<tr><td>' . esc_html( $day['click_date'] ) . '</td><td>' . esc_html( number_format_i18n( (int) $day['clicks'] ) ) . '</td></tr>'; }
        if ( ! $history ) { echo '<tr><td colspan="2">' . esc_html__( 'No redirect clicks recorded yet.', 'ipressed-campaigns' ) . '</td></tr>'; }
        echo '</tbody></table></details></section>';
    }
    private function hidden_action( string $operation, int $id = 0 ): void {
        echo '<input type="hidden" name="action" value="ipressed_campaigns"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
        wp_nonce_field( 'ipressed_campaigns' );
    }
    public function saved(): void {
        $this->guard();
        // Read-only display/filter input; all mutations use separate capability and nonce checks.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
        $search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $channel = isset( $_GET['channel'] ) && is_string( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '';
        $page = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( ! isset( Url::channels()[ $channel ] ) ) { $channel = ''; }
        $store = new Store();
        $total = $store->count( $search, $channel );
        $this->header( __( 'Saved campaigns', 'ipressed-campaigns' ) );
        echo '<p>' . esc_html__( 'Each row is a tracking link. Links sharing a campaign identifier belong to the same campaign. Duplicate a row to add another channel or design.', 'ipressed-campaigns' ) . '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ipressed-campaigns' ) ) . '">' . esc_html__( 'Generate Link', 'ipressed-campaigns' ) . '</a></p><form method="get" class="ipc-filters"><input type="hidden" name="page" value="ipressed-campaigns-saved"><label class="screen-reader-text" for="ipc-filter-search">' . esc_html__( 'Search campaigns', 'ipressed-campaigns' ) . '</label><input type="search" name="s" id="ipc-filter-search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search campaigns', 'ipressed-campaigns' ) . '"><label class="screen-reader-text" for="ipc-filter-channel">' . esc_html__( 'Marketing channel', 'ipressed-campaigns' ) . '</label><select name="channel" id="ipc-filter-channel"><option value="">' . esc_html__( 'All channels', 'ipressed-campaigns' ) . '</option>';
        foreach ( Url::channels() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '"' . selected( $channel, $key, false ) . '>' . esc_html( $label ) . '</option>'; }
        echo '</select><button class="button">' . esc_html__( 'Filter', 'ipressed-campaigns' ) . '</button></form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ipc-export">';
        $this->hidden_action( 'export' );
        echo '<input type="hidden" name="s" value="' . esc_attr( $search ) . '"><input type="hidden" name="channel" value="' . esc_attr( $channel ) . '"><button class="button">' . esc_html__( 'Export filtered campaigns as CSV', 'ipressed-campaigns' ) . '</button></form><div class="ipc-table"><table class="widefat striped"><thead><tr>';
        foreach ( array( __( 'Campaign name', 'ipressed-campaigns' ), __( 'Marketing channel', 'ipressed-campaigns' ), __( 'Promotion type', 'ipressed-campaigns' ), __( 'Destination page', 'ipressed-campaigns' ), __( 'Date created', 'ipressed-campaigns' ), __( 'Short URL', 'ipressed-campaigns' ), __( 'Redirect clicks', 'ipressed-campaigns' ), __( 'Status', 'ipressed-campaigns' ), __( 'Actions', 'ipressed-campaigns' ) ) as $label ) { echo '<th scope="col">' . esc_html( $label ) . '</th>'; }
        echo '</tr></thead><tbody>';
        $rows = $store->listing( $search, $channel, $page );
        foreach ( $rows as $row ) {
            $result = $this->result( $row );
            $edit = admin_url( 'admin.php?page=ipressed-campaigns&edit=' . $row['id'] );
            echo '<tr><td><strong><a href="' . esc_url( $edit ) . '">' . esc_html( $row['name'] ) . '</a></strong><br><code>' . esc_html( $row['campaign_key'] ) . '</code><br>' . esc_html( $row['content'] ) . '</td><td>' . esc_html( Url::channels()[ $row['channel'] ] ?? $row['channel'] ) . '</td><td>' . esc_html( Url::promotions()[ $row['promotion'] ] ?? $row['promotion'] ) . '</td><td><a href="' . esc_url( $row['destination'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $row['destination'] ) . '</a></td><td>' . esc_html( get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) ) ) . '</td><td>' . ( $result['short'] ? '<code>' . esc_html( $result['short'] ) . '</code>' : '—' ) . '</td><td><a href="' . esc_url( $edit ) . '">' . esc_html( number_format_i18n( (int) $row['total_clicks'] ) ) . '</a></td><td>' . esc_html( $row['slug'] ? ( $row['enabled'] ? __( 'Enabled', 'ipressed-campaigns' ) : __( 'Disabled', 'ipressed-campaigns' ) ) : __( 'Direct link', 'ipressed-campaigns' ) ) . '</td><td class="ipc-actions"><a class="button button-small" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'ipressed-campaigns' ) . '</a> <button type="button" class="button button-small ipc-copy-row" data-url="' . esc_attr( $result['tracking'] ) . '">' . esc_html__( 'Copy tracking link', 'ipressed-campaigns' ) . '</button> ';
            if ( $result['short'] ) { echo '<button type="button" class="button button-small ipc-copy-row" data-url="' . esc_attr( $result['short'] ) . '">' . esc_html__( 'Copy short link', 'ipressed-campaigns' ) . '</button> '; }
            echo '<button type="button" class="button button-small ipc-row-qr" data-url="' . esc_attr( $result['short'] ?: $result['tracking'] ) . '">' . esc_html__( 'QR code', 'ipressed-campaigns' ) . '</button>';
            $actions = array( 'duplicate' => __( 'Duplicate', 'ipressed-campaigns' ) );
            if ( $row['slug'] ) { $actions['toggle'] = $row['enabled'] ? __( 'Disable short link', 'ipressed-campaigns' ) : __( 'Enable short link', 'ipressed-campaigns' ); }
            $actions['delete'] = __( 'Delete', 'ipressed-campaigns' );
            foreach ( $actions as $op => $label ) {
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $op === 'delete' ? ' class="ipc-delete"' : '' ) . '>';
                $this->hidden_action( $op, (int) $row['id'] );
                echo '<button class="button-link' . ( $op === 'delete' ? ' button-link-delete' : '' ) . '">' . esc_html( $label ) . '</button></form>';
            }
            echo '</td></tr>';
        }
        if ( ! $rows ) { echo '<tr><td colspan="9">' . esc_html__( 'No campaigns found. Generate your first tracking link to get started.', 'ipressed-campaigns' ) . '</td></tr>'; }
        echo '</tbody></table></div><nav class="tablenav" aria-label="' . esc_attr__( 'Campaign pages', 'ipressed-campaigns' ) . '">';
        echo wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( array( 'page' => 'ipressed-campaigns-saved', 's' => $search, 'channel' => $channel, 'paged' => '%#%' ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => $page, 'total' => max( 1, (int) ceil( $total / 20 ) ) ) ) );
        echo '</nav><dialog id="ipc-qr-dialog"><h2>' . esc_html__( 'Download QR code', 'ipressed-campaigns' ) . '</h2><div id="ipc-dialog-qr"></div><p><a class="button" id="ipc-dialog-png" download="campaign-qr.png">PNG</a> <a class="button" id="ipc-dialog-svg" download="campaign-qr.svg">SVG</a></p><p>' . esc_html__( 'Ensure the short link is enabled and test a scan before printing.', 'ipressed-campaigns' ) . '</p><form method="dialog"><button class="button">' . esc_html__( 'Close', 'ipressed-campaigns' ) . '</button></form></dialog>';
        $this->help(); echo '</div>';
    }
    public function settings(): void {
        $this->guard( true );
        $settings = Settings::get();
        $this->header( __( 'Campaign settings', 'ipressed-campaigns' ) );
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ipc-card ipc-settings">';
        $this->hidden_action( 'settings' );
        $this->field( __( 'Default destination URL', 'ipressed-campaigns' ), 'destination', $settings['destination'], '', 'url', true );
        $this->field( __( 'Short-link prefix', 'ipressed-campaigns' ), 'prefix', $settings['prefix'], __( 'Default: go. Choose an unused path. To protect printed links, this cannot change while any campaign has a short-link slug.', 'ipressed-campaigns' ), 'text', true );
        echo '<p><label><input type="checkbox" name="tracking" value="1"' . checked( $settings['tracking'], 1, false ) . '> ' . esc_html__( 'Record aggregate redirect clicks locally', 'ipressed-campaigns' ) . '</label></p><div class="ipc-field"><label for="ipc-separator">' . esc_html__( 'Campaign naming convention', 'ipressed-campaigns' ) . '</label><select name="separator" id="ipc-separator"><option value="_"' . selected( $settings['separator'], '_', false ) . '>' . esc_html__( 'lowercase_with_underscores', 'ipressed-campaigns' ) . '</option><option value="-"' . selected( $settings['separator'], '-', false ) . '>' . esc_html__( 'lowercase-with-hyphens', 'ipressed-campaigns' ) . '</option></select><p class="description">' . esc_html__( 'Applies when generating or editing a link. Saved links keep their identifiers until edited.', 'ipressed-campaigns' ) . '</p></div>';
        $this->field( __( 'QR code width and height (pixels)', 'ipressed-campaigns' ), 'qr_size', (string) $settings['qr_size'], __( '128–2048 pixels. A four-module white margin is included.', 'ipressed-campaigns' ), 'number', true );
        $this->field( __( 'Daily click retention (days)', 'ipressed-campaigns' ), 'retention', (string) $settings['retention'], __( '1–3650 days, including today. Old daily counts are removed daily; campaign records and lifetime totals remain. Use at least 30 days for complete monthly totals.', 'ipressed-campaigns' ), 'number', true );
        echo '<p><label><input type="checkbox" name="uninstall" value="1"' . checked( $settings['uninstall'], 1, false ) . '> ' . esc_html__( 'Permanently remove plugin data when the plugin is deleted', 'ipressed-campaigns' ) . '</label></p><p class="description">' . esc_html__( 'Deactivation always keeps your data. Deleting plugin data also removes all branded redirects.', 'ipressed-campaigns' ) . '</p>';
        $usage = Usage::state();
        echo '<fieldset class="ipc-usage"><legend><strong>' . esc_html__( 'Optional usage reporting', 'ipressed-campaigns' ) . '</strong></legend><p><label><input type="checkbox" name="usage_reporting" value="1"' . checked( $usage['enabled'], true, false ) . '> ' . esc_html__( 'Help improve iPressed Campaigns by sharing usage statistics with iPressed Web', 'ipressed-campaigns' ) . '</label></p><p class="description">' . esc_html__( 'Off by default. Sends routine reports at most once a day, plus a report after a plugin upgrade. Extra upgrade reports and their retries are limited to once an hour. Reports contain a random installation ID, plugin/WordPress/PHP versions, number of saved links and short links, and whether local click counting is enabled. It never sends your website address, campaign content, visitor clicks, customer details or email address. Our hosting provider receives your server IP when a request connects. All features work without reporting.', 'ipressed-campaigns' ) . '</p><p class="description">' . esc_html__( 'Untick and save to stop reports and request deletion. Failed deletions retry daily while active. Deactivation also stops reporting and attempts deletion; inactive records expire after 90 days. Reactivation does not opt you back in.', 'ipressed-campaigns' ) . ' <a href="https://web.ipressed.co.uk/privacy/#plugin-usage" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Usage reporting privacy notice', 'ipressed-campaigns' ) . '</a></p>';
        if ( $usage['pending_delete'] ) { echo '<p role="status">' . esc_html__( 'Reporting is off. Remote deletion is pending and will be retried. Please leave reporting off until this completes.', 'ipressed-campaigns' ) . '</p>'; }
        elseif ( $usage['last_sent'] ) { echo '<p>' . esc_html__( 'Last successful report (UTC):', 'ipressed-campaigns' ) . ' ' . esc_html( gmdate( 'Y-m-d H:i', $usage['last_sent'] ) ) . '</p>'; }
        echo '</fieldset>';
        submit_button( __( 'Save settings', 'ipressed-campaigns' ) );
        echo '</form><section class="ipc-card"><h2>' . esc_html__( 'Giving marketing staff access', 'ipressed-campaigns' ) . '</h2><p>' . esc_html__( 'Administrators receive campaign access automatically. Grant the manage_ipressed_campaigns capability to another role using your preferred role editor or WP-CLI. Only administrators with manage_options can change these settings.', 'ipressed-campaigns' ) . '</p></section>';
        $this->help(); echo '</div>';
    }
    private function help(): void {
        echo '<section class="ipc-card ipc-help"><h2>' . esc_html__( 'Finding your campaign results', 'ipressed-campaigns' ) . '</h2><p>' . esc_html__( 'In Google Analytics 4, open Reports → Acquisition → Traffic acquisition. Choose Session campaign or Session source / medium as the table dimension. Report navigation can vary by property.', 'ipressed-campaigns' ) . '</p><p>' . esc_html__( 'Use your existing analytics setup to measure sessions, key events and WooCommerce purchases. This plugin adds tracking labels; your website must already have analytics and ecommerce tracking configured.', 'ipressed-campaigns' ) . '</p><p>' . esc_html__( 'Printed QR traffic uses the custom medium qr and may appear as Unassigned unless you create a custom channel group. Redirect clicks can include repeat visits and missed bots; they are not unique visitors.', 'ipressed-campaigns' ) . '</p><p><a href="https://support.google.com/analytics/answer/9756891" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Analytics channel definitions', 'ipressed-campaigns' ) . '</a></p></section>';
    }
}
