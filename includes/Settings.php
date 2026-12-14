<?php
namespace IPressed\Campaigns;
defined( 'ABSPATH' ) || exit;

final class Settings {
    public static function defaults(): array {
        return array( 'destination' => home_url( '/' ), 'prefix' => 'go', 'tracking' => 1, 'separator' => '_', 'qr_size' => 512, 'retention' => 365, 'uninstall' => 0 );
    }
    public static function get(): array {
        return wp_parse_args( (array) get_option( 'ipressed_campaigns_settings', array() ), self::defaults() );
    }
    public static function identifier( string $value ): string {
        $slug = sanitize_title( $value );
        return substr( str_replace( '-', self::get()['separator'], $slug ), 0, 190 );
    }
    public static function validate( array $input ): array|\WP_Error {
        $url = Url::destination( (string) ( $input['destination'] ?? home_url( '/' ) ) );
        if ( is_wp_error( $url ) ) { return $url; }
        $prefix = trim( (string) ( $input['prefix'] ?? 'go' ), '/' );
        if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $prefix ) || strlen( $prefix ) > 40 || in_array( $prefix, array( 'wp-admin', 'wp-json', 'wp-content', 'wp-includes', 'feed', 'author', 'category', 'tag', 'search', 'product', 'shop', 'cart', 'checkout', 'my-account', 'index', 'robots', 'sitemap' ), true ) ) {
            return new \WP_Error( 'prefix', __( 'Choose a simple, unused short-link prefix such as go or visit.', 'ipressed-campaigns' ) );
        }
        $destination_path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
        $prefix_path = (string) wp_parse_url( home_url( '/' . $prefix ), PHP_URL_PATH );
        if ( $destination_path === $prefix_path || str_starts_with( $destination_path, $prefix_path . '/' ) ) {
            return new \WP_Error( 'prefix', __( 'The default destination must be outside the chosen short-link prefix.', 'ipressed-campaigns' ) );
        }
        $old = self::get();
        if ( $prefix !== $old['prefix'] ) {
            global $wp_rewrite;
            $reserved = array_keys( (array) $wp_rewrite->endpoints );
            foreach ( (array) $wp_rewrite->endpoints as $endpoint ) { $reserved[] = $endpoint[1]; }
            $reserved = array_merge( $reserved, array_values( get_post_types( array( 'public' => true ) ) ), array_values( get_taxonomies( array( 'public' => true ) ) ) );
            foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
                if ( is_array( $type->rewrite ) ) { $reserved[] = trim( $type->rewrite['slug'], '/' ); }
            }
            if ( get_page_by_path( $prefix, OBJECT, array_values( get_post_types( array( 'public' => true ) ) ) ) || in_array( $prefix, $reserved, true ) ) {
                return new \WP_Error( 'prefix', __( 'That prefix is already used by website content. Choose another.', 'ipressed-campaigns' ) );
            }
            $store = new Store();
            if ( $store->has_short_links() ) {
                return new \WP_Error( 'prefix', __( 'The prefix cannot change while branded links exist, including disabled links. Remove their slugs first to avoid breaking published links.', 'ipressed-campaigns' ) );
            }
        }
        $size = (int) ( $input['qr_size'] ?? 512 );
        $retention = (int) ( $input['retention'] ?? 365 );
        if ( $size < 128 || $size > 2048 || $retention < 1 || $retention > 3650 ) {
            return new \WP_Error( 'range', __( 'QR dimensions must be 128–2048 pixels and retention must be 1–3650 days.', 'ipressed-campaigns' ) );
        }
        return array( 'destination' => $url, 'prefix' => $prefix, 'tracking' => empty( $input['tracking'] ) ? 0 : 1, 'separator' => ( $input['separator'] ?? '_' ) === '-' ? '-' : '_', 'qr_size' => $size, 'retention' => $retention, 'uninstall' => empty( $input['uninstall'] ) ? 0 : 1 );
    }
}
