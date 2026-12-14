<?php
namespace IPressed\Campaigns;
defined( 'ABSPATH' ) || exit;

final class Store {
    private \wpdb $db;
    public string $links;
    public string $clicks;
    public function __construct() {
        global $wpdb;
        $this->db = $wpdb;
        $this->links = $wpdb->prefix . 'ipressed_campaigns';
        $this->clicks = $wpdb->prefix . 'ipressed_campaign_clicks';
    }
    public function install(): void {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $collate = $this->db->get_charset_collate();
        dbDelta( "CREATE TABLE {$this->links} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(190) NOT NULL,
            campaign_key varchar(190) NOT NULL,
            channel varchar(32) NOT NULL,
            promotion varchar(32) NOT NULL,
            destination text NOT NULL,
            content text NOT NULL,
            notes text NOT NULL,
            utm text NOT NULL,
            overrides text NOT NULL,
            slug varchar(100) DEFAULT NULL,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            total_clicks bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY campaign_key (campaign_key),
            KEY channel_created (channel,created_at)
        ) $collate;" );
        dbDelta( "CREATE TABLE {$this->clicks} (
            campaign_id bigint(20) unsigned NOT NULL,
            click_date date NOT NULL,
            clicks bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (campaign_id,click_date),
            KEY click_date (click_date)
        ) $collate;" );
    }
    public function get( int $id ): ?array {
        return $this->db->get_row( $this->db->prepare( "SELECT * FROM {$this->links} WHERE id = %d", $id ), ARRAY_A );
    }
    public function by_slug( string $slug ): ?array {
        return $this->db->get_row( $this->db->prepare( "SELECT * FROM {$this->links} WHERE slug = %s", $slug ), ARRAY_A );
    }
    public function has_short_links(): bool {
        return (bool) $this->db->get_var( "SELECT id FROM {$this->links} WHERE slug IS NOT NULL LIMIT 1" );
    }
    public function collision( string $slug ): bool {
        $path = Settings::get()['prefix'] . '/' . $slug;
        return (bool) get_page_by_path( $path, OBJECT, array_values( get_post_types( array( 'public' => true ) ) ) ) || (bool) url_to_postid( home_url( '/' . $path . '/' ) );
    }
    public function suggest( string $seed ): string {
        $base = substr( sanitize_title( $seed ), 0, 80 ) ?: 'campaign';
        $slug = $base;
        $i = 2;
        while ( $this->by_slug( $slug ) || $this->collision( $slug ) ) {
            $slug = $base . '-' . $i++;
            if ( $i > 100 ) { $slug = $base . '-' . strtolower( wp_generate_password( 10, false ) ); break; }
        }
        return $slug;
    }
    public function save( array $data, int $id = 0 ): int|\WP_Error {
        $old = $id ? $this->get( $id ) : null;
        if ( $id && ! $old ) { return new \WP_Error( 'missing', __( 'This campaign no longer exists.', 'ipressed-campaigns' ) ); }
        if ( $data['slug'] ) {
            $other = $this->by_slug( $data['slug'] );
            if ( ( $other && (int) $other['id'] !== $id ) || $this->collision( $data['slug'] ) ) { return new \WP_Error( 'duplicate', __( 'That short-link slug is already used by a campaign or website content. Choose another.', 'ipressed-campaigns' ) ); }
        }
        $data['updated_at'] = current_time( 'mysql', true );
        if ( $old ) {
            $result = $this->db->update( $this->links, $data, array( 'id' => $id ) );
        } else {
            $data['created_at'] = $data['updated_at'];
            $result = $this->db->insert( $this->links, $data );
            $id = (int) $this->db->insert_id;
        }
        if ( false === $result ) { return new \WP_Error( 'database', __( 'The campaign could not be saved. Its short-link slug may have just been taken; choose another and try again.', 'ipressed-campaigns' ) ); }
        return $id;
    }
    public function delete( int $id ): void {
        $this->db->delete( $this->links, array( 'id' => $id ), array( '%d' ) );
        $this->db->delete( $this->clicks, array( 'campaign_id' => $id ), array( '%d' ) );
    }
    public function toggle( int $id ): bool {
        return false !== $this->db->query( $this->db->prepare( "UPDATE {$this->links} SET enabled = 1 - enabled, updated_at = %s WHERE id = %d AND slug IS NOT NULL", current_time( 'mysql', true ), $id ) );
    }
    private function where( string $search, string $channel ): array {
        $where = '1=1';
        $args = array();
        if ( $search !== '' ) {
            $like = '%' . $this->db->esc_like( $search ) . '%';
            $where .= ' AND (name LIKE %s OR campaign_key LIKE %s OR content LIKE %s)';
            $args = array( $like, $like, $like );
        }
        if ( isset( Url::channels()[ $channel ] ) ) { $where .= ' AND channel = %s'; $args[] = $channel; }
        return array( $where, $args );
    }
    public function listing( string $search = '', string $channel = '', int $page = 1, int $limit = 20 ): array {
        list( $where, $args ) = $this->where( $search, $channel );
        $sql = "SELECT * FROM {$this->links} WHERE $where ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
        return $this->db->get_results( $this->db->prepare( $sql, ...array_merge( $args, array( $limit, ( max( 1, $page ) - 1 ) * $limit ) ) ), ARRAY_A );
    }
    public function count( string $search = '', string $channel = '' ): int {
        list( $where, $args ) = $this->where( $search, $channel );
        $sql = "SELECT COUNT(*) FROM {$this->links} WHERE $where";
        return (int) $this->db->get_var( $args ? $this->db->prepare( $sql, ...$args ) : $sql );
    }
    public function record( int $id ): void {
        // An atomic upsert stores only a site-local date and aggregate count.
        $this->db->query( $this->db->prepare( "INSERT INTO {$this->clicks} (campaign_id, click_date, clicks) SELECT id, %s, 1 FROM {$this->links} WHERE id = %d AND enabled = 1 ON DUPLICATE KEY UPDATE clicks = clicks + 1", current_datetime()->format( 'Y-m-d' ), $id ) );
        $this->db->query( $this->db->prepare( "UPDATE {$this->links} SET total_clicks = total_clicks + 1 WHERE id = %d AND enabled = 1", $id ) );
    }
    public function history( int $id ): array {
        return $this->db->get_results( $this->db->prepare( "SELECT click_date, clicks FROM {$this->clicks} WHERE campaign_id = %d ORDER BY click_date DESC", $id ), ARRAY_A );
    }
    public function stats( int $id ): array {
        $today = current_datetime();
        $sql = $this->db->prepare( "SELECT COALESCE(SUM(CASE WHEN click_date = %s THEN clicks ELSE 0 END),0) AS today, COALESCE(SUM(CASE WHEN click_date >= %s THEN clicks ELSE 0 END),0) AS week, COALESCE(SUM(CASE WHEN click_date >= %s THEN clicks ELSE 0 END),0) AS month FROM {$this->clicks} WHERE campaign_id = %d", $today->format( 'Y-m-d' ), $today->modify( '-6 days' )->format( 'Y-m-d' ), $today->modify( '-29 days' )->format( 'Y-m-d' ), $id );
        $row = $this->get( $id );
        return array_merge( array( 'total' => (int) ( $row['total_clicks'] ?? 0 ) ), array_map( 'intval', $this->db->get_row( $sql, ARRAY_A ) ) );
    }
    public function prune(): void {
        $cutoff = current_datetime()->modify( '-' . ( Settings::get()['retention'] - 1 ) . ' days' )->format( 'Y-m-d' );
        $this->db->query( $this->db->prepare( "DELETE FROM {$this->clicks} WHERE click_date < %s", $cutoff ) );
    }
}
