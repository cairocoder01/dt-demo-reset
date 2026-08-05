<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Restores the site back to the active DT_Demo_Reset_Snapshot: deletes any post
 * (of a registered DT post type) that isn't part of the snapshot, and restores
 * every snapshot post/comment/connection back to its captured state in place -
 * same post IDs every time, so nothing drifts across repeated nightly runs.
 */
class DT_Demo_Reset_Reset {

    const LAST_RUN_OPTION = 'dt_demo_reset_last_run';
    const LAST_RESULT_OPTION = 'dt_demo_reset_last_result';

    // Log/derivative tables that are never part of the snapshot - just wiped every run.
    const DERIVATIVE_TABLE_SUFFIXES = [ 'dt_share', 'dt_notifications', 'dt_activity_log', 'dt_reports', 'dt_reportmeta' ];

    public static function get_last_run() {
        return get_option( self::LAST_RUN_OPTION, false );
    }

    public static function get_last_result() {
        return get_option( self::LAST_RESULT_OPTION, false );
    }

    /**
     * Runs the reset. Returns false (and logs) if there's no snapshot to restore to.
     */
    public static function run() {
        $data = DT_Demo_Reset_Snapshot::get_data();
        if ( empty( $data ) || empty( $data['posts'] ) ) {
            dt_write_log( 'DT_Demo_Reset: no snapshot available, skipping reset run.' );
            return false;
        }

        $post_ids = array_map( 'intval', wp_list_pluck( $data['posts'], 'ID' ) );

        $deleted_posts = self::purge_posts_not_in_snapshot( $data['post_types'], $post_ids );
        [ $restored_posts, $recreated_posts ] = self::restore_posts( $data );
        self::restore_comments( $data, $post_ids );
        self::restore_connections( $data, $post_ids );

        self::set_auto_increment( $GLOBALS['wpdb']->posts, $post_ids );
        self::set_auto_increment( $GLOBALS['wpdb']->comments, wp_list_pluck( $data['comments'], 'comment_ID' ) );
        self::set_auto_increment( $GLOBALS['wpdb']->prefix . 'p2p', wp_list_pluck( $data['p2p'], 'p2p_id' ) );

        self::truncate_derivative_tables();

        $result = [
            'deleted_posts'   => $deleted_posts,
            'restored_posts'  => $restored_posts,
            'recreated_posts' => $recreated_posts,
        ];

        update_option( self::LAST_RUN_OPTION, current_time( 'mysql' ), true );
        update_option( self::LAST_RESULT_OPTION, $result, true );

        return $result;
    }

    private static function purge_posts_not_in_snapshot( array $post_types, array $snapshot_post_ids ): int {
        global $wpdb;

        $placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $current_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type IN (" . $placeholders . ')', $post_types ) );

        $to_purge = array_diff( array_map( 'intval', $current_ids ), $snapshot_post_ids );
        foreach ( $to_purge as $post_id ) {
            wp_delete_post( $post_id, true );
        }

        return count( $to_purge );
    }

    /**
     * @return array{0:int,1:int} [restored count, recreated count]
     */
    private static function restore_posts( array $data ): array {
        global $wpdb;

        $postmeta_by_post = self::group_by( $data['postmeta'], 'post_id' );
        $restored = 0;
        $recreated = 0;

        foreach ( $data['posts'] as $post_row ) {
            $post_id = (int) $post_row['ID'];
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $exists = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID = %d", $post_id ) );

            if ( $exists ) {
                $row = $post_row;
                unset( $row['ID'] );
                $wpdb->update( $wpdb->posts, $row, [ 'ID' => $post_id ] );
                $restored++;
            } else {
                // Explicit-ID insert - the same pattern disciple-tools-demo-content's
                // SQL importer already uses to reproduce posts at fixed IDs.
                $wpdb->insert( $wpdb->posts, $post_row );
                $recreated++;
            }

            $wpdb->delete( $wpdb->postmeta, [ 'post_id' => $post_id ] );
            foreach ( $postmeta_by_post[ $post_id ] ?? [] as $meta_row ) {
                unset( $meta_row['meta_id'] );
                $wpdb->insert( $wpdb->postmeta, $meta_row );
            }
        }

        return [ $restored, $recreated ];
    }

    private static function restore_comments( array $data, array $post_ids ) {
        global $wpdb;

        if ( empty( $post_ids ) ) {
            return;
        }

        $placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $current_comment_ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM $wpdb->comments WHERE comment_post_ID IN (" . $placeholders . ')', $post_ids ) );

        if ( ! empty( $current_comment_ids ) ) {
            $comment_placeholders = implode( ',', array_fill( 0, count( $current_comment_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->commentmeta WHERE comment_id IN (" . $comment_placeholders . ')', $current_comment_ids ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->comments WHERE comment_ID IN (" . $comment_placeholders . ')', $current_comment_ids ) );
        }

        $commentmeta_by_comment = self::group_by( $data['commentmeta'], 'comment_id' );
        foreach ( $data['comments'] as $comment_row ) {
            $comment_id = (int) $comment_row['comment_ID'];
            $wpdb->insert( $wpdb->comments, $comment_row );
            foreach ( $commentmeta_by_comment[ $comment_id ] ?? [] as $meta_row ) {
                unset( $meta_row['meta_id'] );
                $wpdb->insert( $wpdb->commentmeta, $meta_row );
            }
        }
    }

    private static function restore_connections( array $data, array $post_ids ) {
        global $wpdb;

        if ( empty( $post_ids ) ) {
            return;
        }

        $p2p_table = $wpdb->prefix . 'p2p';
        $p2pmeta_table = $wpdb->prefix . 'p2pmeta';

        $placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
        $p2p_sql = 'SELECT p2p_id FROM ' . $p2p_table . ' WHERE p2p_from IN (' . $placeholders . ') OR p2p_to IN (' . $placeholders . ')';
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $current_p2p_ids = $wpdb->get_col( $wpdb->prepare( $p2p_sql, array_merge( $post_ids, $post_ids ) ) );

        if ( ! empty( $current_p2p_ids ) ) {
            $p2p_placeholders = implode( ',', array_fill( 0, count( $current_p2p_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $p2pmeta_table . ' WHERE p2p_id IN (' . $p2p_placeholders . ')', $current_p2p_ids ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $p2p_table . ' WHERE p2p_id IN (' . $p2p_placeholders . ')', $current_p2p_ids ) );
        }

        $p2pmeta_by_p2p = self::group_by( $data['p2pmeta'], 'p2p_id' );
        foreach ( $data['p2p'] as $p2p_row ) {
            $p2p_id = (int) $p2p_row['p2p_id'];
            $wpdb->insert( $p2p_table, $p2p_row );
            foreach ( $p2pmeta_by_p2p[ $p2p_id ] ?? [] as $meta_row ) {
                unset( $meta_row['meta_id'] );
                $wpdb->insert( $p2pmeta_table, $meta_row );
            }
        }
    }

    private static function set_auto_increment( string $table, array $ids ) {
        global $wpdb;

        if ( empty( $ids ) ) {
            return;
        }

        $next = max( array_map( 'intval', $ids ) ) + 1;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( "ALTER TABLE $table AUTO_INCREMENT = $next" );
    }

    private static function truncate_derivative_tables() {
        global $wpdb;

        foreach ( self::DERIVATIVE_TABLE_SUFFIXES as $suffix ) {
            $table = $wpdb->prefix . $suffix;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query( "TRUNCATE TABLE $table" );
        }
    }

    private static function group_by( array $rows, string $key ): array {
        $grouped = [];
        foreach ( $rows as $row ) {
            $grouped[ (int) $row[ $key ] ][] = $row;
        }
        return $grouped;
    }
}
