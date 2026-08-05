<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Schedules DT_Demo_Reset_Reset::run() via WP-Cron on the frequency configured
 * in the Schedule admin tab: either daily at a specific time, or every N hours.
 */
class DT_Demo_Reset_Cron {

    const HOOK = 'dt_demo_reset_run_event';
    const SETTINGS_OPTION = 'dt_demo_reset_schedule';
    const CUSTOM_SCHEDULE = 'dt_demo_reset_interval';

    public function __construct() {
        add_action( self::HOOK, [ __CLASS__, 'handle_event' ] );
        add_filter( 'cron_schedules', [ __CLASS__, 'register_custom_schedule' ] ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
    }

    public static function register_custom_schedule( $schedules ) {
        $settings = self::get_settings();
        $hours = max( 1, (int) $settings['interval_hours'] );

        $schedules[ self::CUSTOM_SCHEDULE ] = [
            'interval' => $hours * HOUR_IN_SECONDS,
            'display'  => sprintf(
                /* translators: %d: number of hours */
                __( 'Every %d hours (Demo Reset)', 'dt-demo-reset' ),
                $hours
            ),
        ];

        return $schedules;
    }

    public static function handle_event() {
        DT_Demo_Reset_Reset::run();
    }

    public static function get_settings(): array {
        return wp_parse_args( get_option( self::SETTINGS_OPTION, [] ), [
            'enabled'        => false,
            'mode'           => 'daily',
            'time'           => '02:00',
            'interval_hours' => 6,
        ] );
    }

    public static function update_settings( array $settings ) {
        update_option( self::SETTINGS_OPTION, $settings, true );
        self::maybe_schedule();
    }

    public static function next_scheduled() {
        return wp_next_scheduled( self::HOOK );
    }

    /**
     * Re-schedules the cron event to match current settings. Safe to call any
     * number of times (on activation, and whenever the Schedule tab is saved).
     */
    public static function maybe_schedule() {
        self::unschedule();

        $settings = self::get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $recurrence = 'daily' === $settings['mode'] ? 'daily' : self::CUSTOM_SCHEDULE;
        wp_schedule_event( self::calculate_first_run( $settings ), $recurrence, self::HOOK );
    }

    public static function unschedule() {
        wp_clear_scheduled_hook( self::HOOK );
    }

    private static function calculate_first_run( array $settings ): int {
        if ( 'daily' === $settings['mode'] ) {
            $parts = explode( ':', $settings['time'] ?: '02:00' );
            $hour = isset( $parts[0] ) ? (int) $parts[0] : 2;
            $minute = isset( $parts[1] ) ? (int) $parts[1] : 0;

            $next = new DateTime( 'now', wp_timezone() );
            $next->setTime( $hour, $minute, 0 );
            if ( $next->getTimestamp() <= time() ) {
                $next->modify( '+1 day' );
            }

            return $next->getTimestamp();
        }

        $hours = max( 1, (int) $settings['interval_hours'] );
        return time() + ( $hours * HOUR_IN_SECONDS );
    }
}

new DT_Demo_Reset_Cron();
