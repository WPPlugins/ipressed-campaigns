<?php
namespace IPressed\Campaigns;
defined( 'ABSPATH' ) || exit;

final class Redirector {
    public static function countable( array $server ): bool {
        if ( ( $server['REQUEST_METHOD'] ?? '' ) !== 'GET' ) { return false; }
        $agent = is_string( $server['HTTP_USER_AGENT'] ?? null ) ? $server['HTTP_USER_AGENT'] : '';
        foreach ( array( 'HTTP_PURPOSE', 'HTTP_SEC_PURPOSE', 'HTTP_X_PURPOSE' ) as $header ) {
            if ( isset( $server[ $header ] ) && ! is_string( $server[ $header ] ) ) { return false; }
        }
        if ( ! $agent || preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|facebot|whatsapp|telegram|discord|slack|skype|pinterest|linkedinbot|headless|lighthouse|curl|wget|python|monitor|uptime|scanner/i', $agent ) ) { return false; }
        if ( preg_match( '/prefetch|prerender|preview/i', ( $server['HTTP_PURPOSE'] ?? '' ) . ' ' . ( $server['HTTP_SEC_PURPOSE'] ?? '' ) . ' ' . ( $server['HTTP_X_PURPOSE'] ?? '' ) ) ) { return false; }
        return true;
    }
    public function resolve( string $slug, string $query = '' ): array|\WP_Error {
        $row = ( new Store() )->by_slug( $slug );
        if ( ! $row || ! $row['enabled'] ) { return new \WP_Error( 'missing', __( 'This campaign link is unavailable.', 'ipressed-campaigns' ) ); }
        $destination = Url::destination( $row['destination'] );
        if ( is_wp_error( $destination ) ) { return $destination; }
        return array( 'id' => (int) $row['id'], 'url' => Url::with_extras( Url::generate( $destination, json_decode( $row['utm'], true ) ?: array() ), $query ) );
    }
    public function handle(): void {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
        $method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
        if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) { return; }
        $request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $query_string = isset( $_SERVER['QUERY_STRING'] ) && is_string( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';
        $slug = '';
        // Public read-only redirect links cannot require a logged-in nonce.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ( ! get_option( 'permalink_structure' ) && isset( $_GET['ipressed_campaign'] ) && is_string( $_GET['ipressed_campaign'] ) ) {
            $slug = sanitize_text_field( wp_unslash( $_GET['ipressed_campaign'] ) );
        } else {
            $path = wp_parse_url( $request_uri, PHP_URL_PATH );
            $base = wp_parse_url( home_url( '/' . Settings::get()['prefix'] . '/' ), PHP_URL_PATH );
            if ( ! is_string( $path ) || ! preg_match( '~^' . preg_quote( $base, '~' ) . '([a-z0-9]+(?:-[a-z0-9]+)*)/?$~D', $path, $matches ) ) { return; }
            // Existing content and routes always take precedence over a pretty short link.
            if ( ! is_404() ) { return; }
            $slug = $matches[1];
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug ) || strlen( $slug ) > 100 ) { return; }
        $resolved = $this->resolve( $slug, $query_string );
        // DONOTCACHEPAGE is the cache-plugin interoperability constant.
        if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
        nocache_headers();
        if ( is_wp_error( $resolved ) ) {
            status_header( 404 );
            wp_die( esc_html__( 'This campaign link is unavailable.', 'ipressed-campaigns' ), esc_html__( 'Link unavailable', 'ipressed-campaigns' ), array( 'response' => 404 ) );
        }
        if ( wp_safe_redirect( $resolved['url'], 302, 'iPressed Campaigns' ) ) {
            if ( Settings::get()['tracking'] ) {
                // Only these headers are needed; never pass the entire raw server array.
                $counting_headers = array( 'REQUEST_METHOD' => $method );
                foreach ( array( 'HTTP_USER_AGENT', 'HTTP_PURPOSE', 'HTTP_SEC_PURPOSE', 'HTTP_X_PURPOSE' ) as $header ) {
                    $counting_headers[ $header ] = isset( $_SERVER[ $header ] ) && is_string( $_SERVER[ $header ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) : '';
                }
                if ( self::countable( $counting_headers ) ) { ( new Store() )->record( $resolved['id'] ); }
            }
            exit;
        }
    }
}
