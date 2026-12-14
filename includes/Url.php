<?php
namespace IPressed\Campaigns;
defined( 'ABSPATH' ) || exit;

final class Url {
    public static function channels(): array {
        return array( 'facebook' => __( 'Facebook', 'ipressed-campaigns' ), 'instagram' => __( 'Instagram', 'ipressed-campaigns' ), 'tiktok' => __( 'TikTok', 'ipressed-campaigns' ), 'linkedin' => __( 'LinkedIn', 'ipressed-campaigns' ), 'youtube' => __( 'YouTube', 'ipressed-campaigns' ), 'google' => __( 'Google', 'ipressed-campaigns' ), 'newsletter' => __( 'Email newsletter', 'ipressed-campaigns' ), 'whatsapp' => __( 'WhatsApp', 'ipressed-campaigns' ), 'flyer' => __( 'Printed flyer', 'ipressed-campaigns' ), 'poster' => __( 'Printed poster', 'ipressed-campaigns' ), 'banner' => __( 'Printed banner', 'ipressed-campaigns' ), 'business-card' => __( 'Business card', 'ipressed-campaigns' ), 'other' => __( 'Other', 'ipressed-campaigns' ) );
    }
    public static function promotions(): array {
        return array( 'organic' => __( 'Organic post', 'ipressed-campaigns' ), 'paid' => __( 'Paid advertisement', 'ipressed-campaigns' ), 'story' => __( 'Story', 'ipressed-campaigns' ), 'video' => __( 'Video', 'ipressed-campaigns' ), 'email' => __( 'Email', 'ipressed-campaigns' ), 'message' => __( 'Direct message', 'ipressed-campaigns' ), 'qr' => __( 'Printed QR code', 'ipressed-campaigns' ), 'other' => __( 'Other', 'ipressed-campaigns' ) );
    }
    public static function options(): array {
        $social = array( 'organic', 'paid', 'story', 'video', 'message', 'other' );
        return array( 'facebook' => $social, 'instagram' => $social, 'tiktok' => array( 'organic', 'paid', 'story', 'video', 'other' ), 'linkedin' => $social, 'youtube' => array( 'video', 'paid', 'organic', 'other' ), 'google' => array( 'paid', 'organic', 'other' ), 'newsletter' => array( 'email', 'other' ), 'whatsapp' => array( 'message', 'story', 'other' ), 'flyer' => array( 'qr', 'other' ), 'poster' => array( 'qr', 'other' ), 'banner' => array( 'qr', 'other' ), 'business-card' => array( 'qr', 'other' ), 'other' => array_keys( self::promotions() ) );
    }
    public static function attribution( string $channel, string $promotion ): array {
        $medium = 'referral';
        if ( in_array( $channel, array( 'facebook', 'instagram', 'linkedin' ), true ) ) { $medium = $promotion === 'paid' ? 'paid_social' : 'social'; }
        if ( in_array( $channel, array( 'youtube', 'tiktok' ), true ) ) { $medium = $promotion === 'paid' ? 'paid_video' : 'video'; }
        if ( $channel === 'google' ) { $medium = $promotion === 'paid' ? 'cpc' : 'organic'; }
        if ( $channel === 'newsletter' || $promotion === 'email' ) { $medium = 'email'; }
        if ( in_array( $channel, array( 'flyer', 'poster', 'banner', 'business-card' ), true ) || $promotion === 'qr' ) { $medium = 'qr'; }
        if ( $channel === 'other' && $promotion === 'paid' ) { $medium = 'paid'; }
        return array( 'utm_source' => str_replace( '-', '_', $channel ), 'utm_medium' => $medium );
    }
    public static function destination( string $url ): string|\WP_Error {
        $url = trim( $url );
        $parts = wp_parse_url( $url );
        $home = wp_parse_url( home_url( '/' ) );
        // Compare the origin explicitly; wp_safe_redirect's host check alone allows other ports.
        if ( ! is_array( $parts ) || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || strtolower( $parts['host'] ) !== strtolower( $home['host'] ) || $parts['scheme'] !== $home['scheme'] || ( $parts['port'] ?? ( $parts['scheme'] === 'https' ? 443 : 80 ) ) !== ( $home['port'] ?? ( $home['scheme'] === 'https' ? 443 : 80 ) ) || strlen( $url ) > 4096 ) {
            return new \WP_Error( 'destination', __( 'Enter a full URL on this website, using the same domain and http/https as the homepage.', 'ipressed-campaigns' ) );
        }
        $path = rawurldecode( $parts['path'] ?? '/' );
        $base = trailingslashit( $home['path'] ?? '/' );
        $prefix = Settings::get()['prefix'];
        if ( str_contains( $path, '\\' ) || preg_match( '~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f%]~', $path ) || ( $path !== rtrim( $base, '/' ) && ! str_starts_with( $path, $base ) ) || preg_match( '~^' . preg_quote( $base . $prefix, '~' ) . '(?:/|$)~', $path ) ) {
            return new \WP_Error( 'destination', __( 'Choose a page within this website, outside the branded short-link path.', 'ipressed-campaigns' ) );
        }
        parse_str( $parts['query'] ?? '', $query );
        if ( array_key_exists( 'ipressed_campaign', $query ) ) { return new \WP_Error( 'loop', __( 'A short link cannot be used as a destination.', 'ipressed-campaigns' ) ); }
        return esc_url_raw( $url, array( 'https', 'http' ) );
    }
    public static function generate( string $destination, array $utm ): string {
        $parts = explode( '#', $destination, 2 );
        $base = explode( '?', $parts[0], 2 );
        $pairs = array();
        foreach ( explode( '&', $base[1] ?? '' ) as $pair ) {
            if ( $pair !== '' && ! preg_match( '/^utm_/i', urldecode( explode( '=', $pair, 2 )[0] ) ) ) { $pairs[] = $pair; }
        }
        foreach ( $utm as $key => $value ) {
            if ( in_array( $key, array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' ), true ) && $value !== '' ) { $pairs[] = $key . '=' . rawurlencode( $value ); }
        }
        return $base[0] . ( $pairs ? '?' . implode( '&', $pairs ) : '' ) . ( isset( $parts[1] ) ? '#' . $parts[1] : '' );
    }
    public static function with_extras( string $url, string $query ): string {
        $parts = wp_parse_url( $url );
        $existing = array();
        foreach ( explode( '&', $parts['query'] ?? '' ) as $pair ) { $existing[] = strtolower( urldecode( explode( '=', $pair, 2 )[0] ) ); }
        $extras = array();
        $blocked = array( 'ipressed_campaign', 'redirect', 'redirect_to', 'url', 'next', 'action', 'rest_route', 'p', 'page_id', 'page', 'pagename', 'name', 'post_type', 'preview', 's', 'feed', 'attachment_id', 'author', 'cat', 'taxonomy', 'term' );
        foreach ( explode( '&', substr( $query, 0, 4096 ) ) as $pair ) {
            $kv = explode( '=', $pair, 2 );
            $key = urldecode( $kv[0] );
            $lower = strtolower( $key );
            if ( ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $key ) || str_starts_with( $lower, 'utm_' ) || in_array( $lower, $existing, true ) || in_array( $lower, $blocked, true ) ) { continue; }
            $value = urldecode( $kv[1] ?? '' );
            if ( strlen( $value ) > 512 || preg_match( '/[\x00-\x1f\x7f]/', $value ) ) { continue; }
            $extras[] = rawurlencode( $key ) . '=' . rawurlencode( $value );
            $existing[] = $lower;
        }
        if ( ! $extras ) { return $url; }
        $fragment = explode( '#', $url, 2 );
        return $fragment[0] . ( str_contains( $fragment[0], '?' ) ? '&' : '?' ) . implode( '&', $extras ) . ( isset( $fragment[1] ) ? '#' . $fragment[1] : '' );
    }
    public static function short( string $slug ): string {
        if ( ! get_option( 'permalink_structure' ) ) { return add_query_arg( 'ipressed_campaign', $slug, home_url( '/' ) ); }
        return home_url( '/' . Settings::get()['prefix'] . '/' . $slug . '/' );
    }
    public static function prepare( array $input ): array|\WP_Error {
        $destination = self::destination( (string) ( $input['destination'] ?? '' ) );
        if ( is_wp_error( $destination ) ) { return $destination; }
        $name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
        $channel = sanitize_key( $input['channel'] ?? '' );
        $promotion = sanitize_key( $input['promotion'] ?? '' );
        if ( ! $name || strlen( $name ) > 190 || ! isset( self::channels()[ $channel ] ) || ! in_array( $promotion, self::options()[ $channel ], true ) ) { return new \WP_Error( 'fields', __( 'Enter a campaign name (up to 190 bytes), and choose a channel and promotion type.', 'ipressed-campaigns' ) ); }
        $utm = self::attribution( $channel, $promotion );
        $utm['utm_campaign'] = Settings::identifier( $name );
        $utm['utm_content'] = Settings::identifier( sanitize_text_field( (string) ( $input['content'] ?? '' ) ) );
        $utm['utm_term'] = '';
        $overrides = array();
        foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' ) as $key ) {
            $value = sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
            if ( strlen( $value ) > 190 ) { return new \WP_Error( 'utm', __( 'Advanced values must be 190 bytes or fewer.', 'ipressed-campaigns' ) ); }
            $overrides[ $key ] = $value;
            if ( $value !== '' ) { $utm[ $key ] = $value; }
        }
        if ( ! $utm['utm_campaign'] ) { return new \WP_Error( 'name', __( 'Use a campaign name that produces a URL identifier, or enter one in Advanced options.', 'ipressed-campaigns' ) ); }
        $slug = trim( (string) ( $input['slug'] ?? '' ) );
        if ( $slug !== '' && ( strlen( $slug ) > 100 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug ) ) ) { return new \WP_Error( 'slug', __( 'Use up to 100 lowercase letters, numbers and single hyphens for the short-link slug.', 'ipressed-campaigns' ) ); }
        return array( 'name' => $name, 'campaign_key' => $utm['utm_campaign'], 'channel' => $channel, 'promotion' => $promotion, 'destination' => $destination, 'content' => sanitize_text_field( (string) ( $input['content'] ?? '' ) ), 'notes' => sanitize_textarea_field( substr( (string) ( $input['notes'] ?? '' ), 0, 10000 ) ), 'utm' => wp_json_encode( $utm ), 'overrides' => wp_json_encode( $overrides ), 'slug' => $slug ?: null, 'enabled' => empty( $input['enabled'] ) ? 0 : 1 );
    }
}
