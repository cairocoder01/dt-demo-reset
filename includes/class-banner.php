<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Renders a small fixed notice bar on both the front-end and wp-admin telling
 * visitors this is a demo site that resets on a schedule. Only shows when the
 * banner is enabled in the Schedule admin tab.
 */
class DT_Demo_Reset_Banner {

    const SETTINGS_OPTION = 'dt_demo_reset_banner';

    public function __construct() {
        add_action( 'wp_footer', [ $this, 'render' ] );
        add_action( 'admin_footer', [ $this, 'render' ] );
    }

    public static function get_settings(): array {
        return wp_parse_args( get_option( self::SETTINGS_OPTION, [] ), [
            'enabled' => false,
            'message' => '',
        ] );
    }

    public static function update_settings( array $settings ) {
        update_option( self::SETTINGS_OPTION, $settings, true );
    }

    public function render() {
        $settings = self::get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $message = trim( (string) $settings['message'] );
        if ( '' === $message ) {
            $message = $this->default_message();
        }
        ?>
        <div id="dt-demo-reset-banner" style="position:fixed;left:0;right:0;bottom:0;z-index:99999;background:#b45309;color:#fff;text-align:center;padding:8px 16px;font-size:13px;line-height:1.4;box-shadow:0 -1px 4px rgba(0,0,0,.2);">
            <?php echo esc_html( $message ); ?>
        </div>
        <?php
    }

    private function default_message(): string {
        $schedule = DT_Demo_Reset_Cron::get_settings();

        if ( empty( $schedule['enabled'] ) ) {
            return __( 'This is a demo site.', 'dt-demo-reset' );
        }

        $when = 'daily' === $schedule['mode']
            ? sprintf(
                /* translators: %s: time of day, e.g. "02:00" */
                __( 'daily at %s', 'dt-demo-reset' ),
                $schedule['time']
            )
            : sprintf(
                /* translators: %d: number of hours */
                __( 'every %d hours', 'dt-demo-reset' ),
                (int) $schedule['interval_hours']
            );

        $message = sprintf(
            /* translators: %s: reset frequency description, e.g. "daily at 02:00" */
            __( 'This is a demo site — all data resets %s.', 'dt-demo-reset' ),
            $when
        );

        $last_run = DT_Demo_Reset_Reset::get_last_run();
        if ( $last_run ) {
            $message .= ' ' . sprintf(
                /* translators: %s: human-readable time since last reset, e.g. "3 hours" */
                __( 'Last reset: %s ago.', 'dt-demo-reset' ),
                human_time_diff( strtotime( $last_run ) )
            );
        }

        return $message;
    }
}

new DT_Demo_Reset_Banner();
