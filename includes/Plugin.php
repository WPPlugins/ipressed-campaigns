<?php
namespace IPressed\Campaigns;
defined( 'ABSPATH' ) || exit;

final class Plugin {
    public static function activate( bool $network_wide = false ): void {
        // Site-level activation keeps storage, settings and capabilities isolated.
        if ( is_multisite() && $network_wide ) { wp_die( esc_html__( 'Activate iPressed Campaigns separately on each site, rather than network activating it.', 'ipressed-campaigns' ) ); }
        ( new Store() )->install();
        $admin = get_role( 'administrator' );
        if ( $admin ) { $admin->add_cap( CAPABILITY ); }
        add_option( 'ipressed_campaigns_settings', Settings::defaults(), '', false );
        update_option( 'ipressed_campaigns_version', VERSION, false );
        if ( ! wp_next_scheduled( 'ipressed_campaigns_cleanup' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ipressed_campaigns_cleanup' ); }
    }
    public static function deactivate(): void { Usage::deactivate(); wp_clear_scheduled_hook( 'ipressed_campaigns_cleanup' ); }
    public static function boot(): void {
        add_action( Usage::HOOK, array( Usage::class, 'send' ) );
        add_action( Usage::UPDATE_HOOK, array( Usage::class, 'send' ) );
        add_action( 'init', array( Usage::class, 'schedule' ) );
        add_action( 'init', static function () {
            if ( get_option( 'ipressed_campaigns_version' ) !== VERSION ) { self::activate(); }
        } );
        add_action( 'ipressed_campaigns_cleanup', static function () { ( new Store() )->prune(); } );
        // WooCommerce otherwise treats a campaign-only marketer as a storefront customer.
        add_filter( 'woocommerce_prevent_admin_access', static function ( bool $prevent ): bool {
            return current_user_can( CAPABILITY ) ? false : $prevent;
        } );
        add_filter( 'login_redirect', static function ( string $redirect, string $requested, $user ): string {
            if ( $user instanceof \WP_User && $user->has_cap( CAPABILITY ) && ! $user->has_cap( 'edit_posts' ) && ( $requested === '' || $requested === admin_url() || $requested === admin_url( 'index.php' ) ) ) {
                return admin_url( 'admin.php?page=ipressed-campaigns' );
            }
            return $redirect;
        }, 10, 3 );
        add_action( 'template_redirect', array( new Redirector(), 'handle' ), 1 );
        if ( is_admin() ) { ( new Admin() )->hooks(); }
        add_filter( 'plugin_action_links_' . plugin_basename( FILE ), static function ( array $links ): array {
            if ( current_user_can( CAPABILITY ) ) { array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ipressed-campaigns' ) ) . '">' . esc_html__( 'Generate Link', 'ipressed-campaigns' ) . '</a>' ); }
            return $links;
        } );
    }
}
