<?php
namespace IPressed\Campaigns;
defined( 'ABSPATH' ) || exit;

/** Optional, administrator-controlled product reporting. Never called on visitor redirects. */
final class Usage {
    public const OPTION = 'ipressed_campaigns_usage';
    public const HOOK = 'ipressed_campaigns_usage_report';
    public const UPDATE_HOOK = 'ipressed_campaigns_usage_update';
    public const ATTEMPT_OPTION = 'ipressed_campaigns_usage_upgrade_attempt';
    public const ENDPOINT = 'https://web.ipressed.co.uk/plugin-usage.php';

    public static function state(): array {
        $state = wp_parse_args( (array) get_option( self::OPTION, array() ), array( 'enabled' => false, 'id' => '', 'token' => '', 'last_sent' => 0, 'last_sent_version' => '', 'pending_delete' => false ) );
        $attempt = (array) get_option( self::ATTEMPT_OPTION, array() );
        $state['last_upgrade_attempt'] = ( $attempt['id'] ?? '' ) === $state['id'] ? (int) ( $attempt['at'] ?? 0 ) : 0;
        return $state;
    }
    private static function upgraded( array $state ): bool {
        // Older releases did not remember the reported version; refresh once on migration.
        return $state['last_sent'] > 0 && ( $state['last_sent_version'] === '' || version_compare( VERSION, $state['last_sent_version'], '>' ) );
    }
    public static function schedule(): void {
        $state = self::state();
        if ( ( $state['enabled'] || $state['pending_delete'] ) && ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
        }
        if ( $state['enabled'] && ! $state['pending_delete'] && self::upgraded( $state ) ) {
            if ( ! wp_next_scheduled( self::UPDATE_HOOK ) ) {
                wp_schedule_single_event( max( time() + MINUTE_IN_SECONDS, (int) $state['last_upgrade_attempt'] + HOUR_IN_SECONDS ), self::UPDATE_HOOK );
            }
        } else {
            wp_clear_scheduled_hook( self::UPDATE_HOOK );
        }
    }
    public static function consent( bool $enabled ): void {
        $state = self::state();
        if ( $enabled && ! $state['enabled'] ) {
            // A pending withdrawal must complete before starting a fresh reporting identity.
            if ( $state['pending_delete'] ) { self::send(); $state = self::state(); }
            if ( $state['pending_delete'] ) { return; }
            $state = array( 'enabled' => true, 'id' => wp_generate_uuid4(), 'token' => bin2hex( random_bytes( 32 ) ), 'last_sent' => 0, 'pending_delete' => false );
        } elseif ( ! $enabled && $state['id'] ) {
            $state['enabled'] = false;
            $state['pending_delete'] = true;
        }
        update_option( self::OPTION, $state, false );
        self::schedule();
        if ( $state['pending_delete'] ) { self::send(); }
    }
    public static function payload(): array {
        global $wpdb, $wp_version;
        $store = new Store();
        // Only numeric feature totals. No names, URLs, content, visitor counts or identifiers.
        return array(
            'plugin_version' => VERSION,
            'wordpress_version' => $wp_version,
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'campaign_count' => min( 1000000, $store->count() ),
            // Intentional daily aggregate over our private table; caching would hide current adoption.
            'short_link_count' => min( 1000000, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE slug IS NOT NULL', $store->links ) ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            'local_click_tracking' => ! empty( Settings::get()['tracking'] ),
        );
    }
    public static function send(): void {
        $state = self::state();
        if ( ! $state['id'] || ( ! $state['enabled'] && ! $state['pending_delete'] ) ) { return; }
        $upgraded = $state['enabled'] && ! $state['pending_delete'] && self::upgraded( $state );
        if ( $state['enabled'] && ! $upgraded && time() - (int) $state['last_sent'] < DAY_IN_SECONDS ) { return; }
        if ( $upgraded && time() - (int) $state['last_upgrade_attempt'] < HOUR_IN_SECONDS ) { return; }
        // Prevent a cron report racing an administrator's withdrawal.
        if ( ! add_option( 'ipressed_campaigns_usage_lock', time(), '', false ) ) {
            if ( (int) get_option( 'ipressed_campaigns_usage_lock' ) < time() - 60 ) { delete_option( 'ipressed_campaigns_usage_lock' ); }
            return;
        }
        try {
            if ( $upgraded ) {
                // Keep retry bookkeeping separate so it cannot overwrite a concurrent withdrawal.
                update_option( self::ATTEMPT_OPTION, array( 'id' => $state['id'], 'at' => time() ), false );
            }
            $body = array( 'action' => $state['pending_delete'] ? 'delete' : 'report', 'id' => $state['id'], 'token' => $state['token'] );
            if ( $state['enabled'] && ! $state['pending_delete'] ) { $body['metrics'] = self::payload(); }
            $response = wp_remote_post( self::ENDPOINT, array(
                'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 1024,
                // WordPress's default user agent contains the site's URL. Override it.
                'user-agent' => 'iPressed-Campaigns-Usage/1',
                'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ),
            ) );
            if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) { return; }
            $result = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! is_array( $result ) || ( $result['ok'] ?? false ) !== true ) { return; }
            $current = self::state();
            if ( $current['id'] !== $state['id'] ) { return; }
            if ( $state['pending_delete'] ) {
                delete_option( self::OPTION );
                delete_option( self::ATTEMPT_OPTION );
                wp_clear_scheduled_hook( self::HOOK );
                wp_clear_scheduled_hook( self::UPDATE_HOOK );
            } else {
                // Preserve a withdrawal made while the HTTP request was in flight.
                $current['last_sent'] = time();
                $current['last_sent_version'] = $body['metrics']['plugin_version'];
                update_option( self::OPTION, $current, false );
            }
        } finally {
            delete_option( 'ipressed_campaigns_usage_lock' );
            self::schedule();
        }
    }
    public static function deactivate(): void {
        self::consent( false );
        wp_clear_scheduled_hook( self::HOOK );
        wp_clear_scheduled_hook( self::UPDATE_HOOK );
    }
}
