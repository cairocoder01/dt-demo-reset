<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Exposes POST dt-demo-reset/v1/run so an external system cron / uptime pinger
 * can trigger the reset directly, instead of relying solely on WP-Cron (which
 * only fires on page-view traffic and can run late on a low-traffic demo site).
 */
class DT_Demo_Reset_Endpoints {

    const SECRET_OPTION = 'dt_demo_reset_rest_secret';

    private static $_instance = null;
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'add_api_routes' ] );
    }

    public function add_api_routes() {
        register_rest_route(
            'dt-demo-reset/v1', '/run', [
                'methods'  => 'POST',
                'callback' => [ $this, 'run' ],
                'permission_callback' => [ $this, 'has_permission' ],
            ]
        );
    }

    public function run( WP_REST_Request $request ) {
        $result = DT_Demo_Reset_Reset::run();

        return rest_ensure_response( [
            'success' => false !== $result,
            'result'  => $result,
        ] );
    }

    public function has_permission( WP_REST_Request $request ) {
        if ( current_user_can( 'manage_dt' ) ) {
            return true;
        }

        $key = (string) $request->get_param( 'key' );
        return '' !== $key && hash_equals( self::get_secret(), $key );
    }

    public static function get_secret(): string {
        $secret = get_option( self::SECRET_OPTION );
        if ( ! $secret ) {
            $secret = self::regenerate_secret();
        }
        return $secret;
    }

    public static function regenerate_secret(): string {
        $secret = wp_generate_password( 32, false );
        update_option( self::SECRET_OPTION, $secret, false );
        return $secret;
    }
}
DT_Demo_Reset_Endpoints::instance();
