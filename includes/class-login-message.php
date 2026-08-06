<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly.

/**
 * Displays an admin-configured message on both the native wp-login.php screen
 * and the Disciple.Tools theme's own SSO login page - useful for showing demo
 * account credentials to visitors of a public demo site.
 *
 * wp-login.php builds its form inline and never calls wp_login_form(), so the
 * only hook available there is the `login_message` filter (fires just below the
 * title, above the form). The DT theme's login page, on the other hand, renders
 * its email/password form via WordPress's own wp_login_form() helper, which
 * exposes the `login_form_top` filter - firing that lands the message right
 * before the <form> tag, i.e. below the "Login" heading. Both are real filters:
 * they must return the accumulated string, not echo it.
 */
class DT_Demo_Reset_Login_Message {

    const SETTINGS_OPTION = 'dt_demo_reset_login_message';

    public function __construct() {
        add_filter( 'login_message', [ $this, 'append_message' ] );
        add_filter( 'login_form_top', [ $this, 'append_message' ] );
    }

    public static function get_settings(): array {
        return wp_parse_args( get_option( self::SETTINGS_OPTION, [] ), [
            'enabled' => false,
            'message' => '',
        ] );
    }

    public static function update_settings( array $settings ) {
        update_option( self::SETTINGS_OPTION, [
            'enabled' => ! empty( $settings['enabled'] ),
            'message' => wp_kses_post( $settings['message'] ?? '' ),
        ], true );
    }

    public function append_message( $content ) {
        return (string) $content . $this->message_html();
    }

    private function message_html(): string {
        $settings = self::get_settings();
        if ( empty( $settings['enabled'] ) || '' === trim( (string) $settings['message'] ) ) {
            return '';
        }

        return '<div id="dt-demo-reset-login-message" style="margin:0 0 16px;padding:12px 16px;background:#fef3c7;border:1px solid #f59e0b;border-radius:4px;color:#92400e;">'
            . nl2br( wp_kses_post( $settings['message'] ) )
            . '</div>';
    }
}

new DT_Demo_Reset_Login_Message();
