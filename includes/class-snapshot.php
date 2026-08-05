<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Captures and stores a single point-in-time copy of every post, comment, and
 * connection on the site (across all registered DT post types) so DT_Demo_Reset_Reset
 * can restore the site back to it later. Stored in wp_options rather than a custom
 * table since only one snapshot is ever kept at a time.
 */
class DT_Demo_Reset_Snapshot {

    const META_OPTION = 'dt_demo_reset_snapshot_meta';
    const DATA_OPTION = 'dt_demo_reset_snapshot_data';

    public static function exists(): bool {
        return (bool) get_option( self::META_OPTION, false );
    }

    public static function get_meta() {
        return get_option( self::META_OPTION, false );
    }

    public static function get_data() {
        return get_option( self::DATA_OPTION, false );
    }

    public static function clear() {
        delete_option( self::META_OPTION );
        delete_option( self::DATA_OPTION );
    }

    /**
     * Captures the current state of all registered post types (posts, postmeta,
     * comments, commentmeta, and p2p connections) and stores it as the active snapshot.
     *
     * @return array The snapshot meta that was saved.
     */
    public static function capture(): array {
        global $wpdb;

        $post_types = DT_Posts::get_post_types();

        $posts = self::get_rows_in(
            "SELECT * FROM $wpdb->posts WHERE post_type IN (" . self::placeholders( $post_types ) . ')',
            $post_types
        );
        $post_ids = wp_list_pluck( $posts, 'ID' );

        $postmeta    = [];
        $comments    = [];
        $commentmeta = [];
        $p2p         = [];
        $p2pmeta     = [];

        if ( ! empty( $post_ids ) ) {
            $postmeta = self::get_rows_in(
                "SELECT * FROM $wpdb->postmeta WHERE post_id IN (" . self::placeholders( $post_ids, '%d' ) . ')',
                $post_ids
            );

            $comments = self::get_rows_in(
                "SELECT * FROM $wpdb->comments WHERE comment_post_ID IN (" . self::placeholders( $post_ids, '%d' ) . ')',
                $post_ids
            );
            $comment_ids = wp_list_pluck( $comments, 'comment_ID' );
            if ( ! empty( $comment_ids ) ) {
                $commentmeta = self::get_rows_in(
                    "SELECT * FROM $wpdb->commentmeta WHERE comment_id IN (" . self::placeholders( $comment_ids, '%d' ) . ')',
                    $comment_ids
                );
            }

            $p2p_table     = $wpdb->prefix . 'p2p';
            $p2pmeta_table = $wpdb->prefix . 'p2pmeta';
            $p2p           = self::get_rows_in(
                "SELECT * FROM $p2p_table WHERE p2p_from IN (" . self::placeholders( $post_ids, '%d' ) . ') OR p2p_to IN (' . self::placeholders( $post_ids, '%d' ) . ')',
                array_merge( $post_ids, $post_ids )
            );
            $p2p_ids = wp_list_pluck( $p2p, 'p2p_id' );
            if ( ! empty( $p2p_ids ) ) {
                $p2pmeta = self::get_rows_in(
                    "SELECT * FROM $p2pmeta_table WHERE p2p_id IN (" . self::placeholders( $p2p_ids, '%d' ) . ')',
                    $p2p_ids
                );
            }
        }

        $data = [
            'post_types'  => $post_types,
            'posts'       => $posts,
            'postmeta'    => $postmeta,
            'comments'    => $comments,
            'commentmeta' => $commentmeta,
            'p2p'         => $p2p,
            'p2pmeta'     => $p2pmeta,
        ];

        $counts = [];
        foreach ( $post_types as $post_type ) {
            $counts[ $post_type ] = count( array_filter( $posts, function( $post ) use ( $post_type ) {
                return $post['post_type'] === $post_type;
            } ) );
        }

        $meta = [
            'created_at' => current_time( 'mysql' ),
            'created_by' => get_current_user_id(),
            'counts'     => $counts,
        ];

        update_option( self::META_OPTION, $meta, true );
        update_option( self::DATA_OPTION, $data, false );

        return $meta;
    }

    private static function placeholders( array $values, string $type = '%s' ): string {
        return implode( ',', array_fill( 0, count( $values ), $type ) );
    }

    private static function get_rows_in( string $sql, array $values ): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );
    }
}
