<?php
/** Remove data only when the site's administrator explicitly enabled deletion. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$ipressed_campaigns_cleanup = static function (): void {
    global $wpdb;
    wp_clear_scheduled_hook( 'ipressed_campaigns_cleanup' );
    require_once __DIR__ . '/includes/Usage.php';
    \IPressed\Campaigns\Usage::deactivate();
    delete_option( 'ipressed_campaigns_usage' );
    delete_option( 'ipressed_campaigns_usage_lock' );
    delete_option( 'ipressed_campaigns_usage_upgrade_attempt' );
    $settings = get_option( 'ipressed_campaigns_settings', array() );
    if ( empty( $settings['uninstall'] ) ) { return; }
    // Table names are derived solely from WordPress's trusted prefix.
    // Intentional removal of this plugin's own tables after explicit administrator consent.
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ipressed_campaign_clicks" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
    // Intentional removal of this plugin's own tables after explicit administrator consent.
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ipressed_campaigns" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
    delete_option( 'ipressed_campaigns_settings' );
    delete_option( 'ipressed_campaigns_version' );
    foreach ( wp_roles()->roles as $role_name => $role_info ) {
        $role = get_role( $role_name );
        if ( $role ) { $role->remove_cap( 'manage_ipressed_campaigns' ); }
    }
    // One-time uninstall lookup needed to remove individual campaign capability grants.
    $ids = get_users( array( 'fields' => 'ID', 'meta_key' => $wpdb->prefix . 'capabilities', 'meta_value' => 'manage_ipressed_campaigns', 'meta_compare' => 'LIKE' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    foreach ( $ids as $id ) { ( new WP_User( $id ) )->remove_cap( 'manage_ipressed_campaigns' ); }
};
if ( is_multisite() ) {
    $ipressed_campaigns_offset = 0;
    do {
        $ipressed_campaigns_sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $ipressed_campaigns_offset ) );
        foreach ( $ipressed_campaigns_sites as $ipressed_campaigns_site ) { switch_to_blog( $ipressed_campaigns_site ); $ipressed_campaigns_cleanup(); restore_current_blog(); }
        $ipressed_campaigns_offset += 100;
    } while ( count( $ipressed_campaigns_sites ) === 100 );
} else { $ipressed_campaigns_cleanup(); }
