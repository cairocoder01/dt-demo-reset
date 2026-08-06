<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly

/**
 * Class DT_Demo_Reset_Menu
 */
class DT_Demo_Reset_Menu {

    public $token = 'dt_demo_reset';
    public $page_title = 'Demo Reset';

    private static $_instance = null;

    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        $this->page_title = __( 'Demo Reset', 'dt-demo-reset' );
    }

    public function register_menu() {
        $this->page_title = __( 'Demo Reset', 'dt-demo-reset' );
        add_submenu_page( 'dt_extensions', $this->page_title, $this->page_title, 'manage_dt', $this->token, [ $this, 'content' ] );
    }

    /**
     * Menu stub. Replaced when Disciple.Tools Theme fully loads.
     */
    public function extensions_menu() {}

    public function content() {
        if ( ! current_user_can( 'manage_dt' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'dt-demo-reset' ) );
        }

        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'snapshot';
        $link = 'admin.php?page=' . $this->token . '&tab=';
        ?>
        <div class="wrap">
            <h2><?php echo esc_html( $this->page_title ) ?></h2>
            <h2 class="nav-tab-wrapper">
                <a href="<?php echo esc_attr( $link ) . 'snapshot' ?>"
                   class="nav-tab <?php echo esc_html( ( 'snapshot' === $tab || ! isset( $_GET['tab'] ) ) ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Snapshot', 'dt-demo-reset' ); ?></a>
                <a href="<?php echo esc_attr( $link ) . 'schedule' ?>"
                   class="nav-tab <?php echo esc_html( ( 'schedule' === $tab ) ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Schedule', 'dt-demo-reset' ); ?></a>
                <a href="<?php echo esc_attr( $link ) . 'login-message' ?>"
                   class="nav-tab <?php echo esc_html( ( 'login-message' === $tab ) ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Login Message', 'dt-demo-reset' ); ?></a>
            </h2>

            <?php
            switch ( $tab ) {
                case 'schedule':
                    ( new DT_Demo_Reset_Tab_Schedule() )->content();
                    break;
                case 'login-message':
                    ( new DT_Demo_Reset_Tab_Login_Message() )->content();
                    break;
                case 'snapshot':
                default:
                    ( new DT_Demo_Reset_Tab_Snapshot() )->content();
                    break;
            }
            ?>
        </div><!-- End wrap -->
        <?php
    }
}
DT_Demo_Reset_Menu::instance();

/**
 * Class DT_Demo_Reset_Tab_Snapshot
 */
class DT_Demo_Reset_Tab_Snapshot {

    public function content() {
        $this->process_form();
        ?>
        <div class="wrap">
            <div id="poststuff">
                <div id="post-body" class="metabox-holder columns-2">
                    <div id="post-body-content">
                        <?php $this->main_column() ?>
                    </div>
                    <div id="postbox-container-1" class="postbox-container">
                        <?php $this->right_column() ?>
                    </div>
                    <div id="postbox-container-2" class="postbox-container"></div>
                </div>
            </div>
        </div>
        <?php
    }

    public function process_form() {
        if ( ! isset( $_POST['dt_demo_reset_nonce'] ) ||
            ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['dt_demo_reset_nonce'] ) ), 'dt_demo_reset_snapshot' ) ) {
            return;
        }

        $post_vars = dt_recursive_sanitize_array( $_POST );

        if ( isset( $post_vars['dt_demo_reset_take_snapshot'] ) ) {
            $meta = DT_Demo_Reset_Snapshot::capture();
            echo '<div class="notice notice-success"><p>' .
                esc_html( sprintf(
                    /* translators: %s: date/time the snapshot was taken */
                    __( 'Snapshot taken on %s.', 'dt-demo-reset' ),
                    $meta['created_at']
                ) ) . '</p></div>';
        } elseif ( isset( $post_vars['dt_demo_reset_clear_snapshot'] ) ) {
            DT_Demo_Reset_Snapshot::clear();
            echo '<div class="notice notice-success"><p>' . esc_html__( 'Snapshot cleared.', 'dt-demo-reset' ) . '</p></div>';
        }
    }

    public function main_column() {
        $meta = DT_Demo_Reset_Snapshot::get_meta();
        ?>
        <table class="widefat striped">
            <thead>
            <tr>
                <th><?php esc_html_e( 'Current Snapshot', 'dt-demo-reset' ); ?></th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php if ( $meta ) : ?>
                <tr>
                    <td>
                        <?php
                        echo esc_html( sprintf(
                            /* translators: %s: date/time the snapshot was taken */
                            __( 'Snapshot in use, taken on %s', 'dt-demo-reset' ),
                            $meta['created_at']
                        ) );
                        ?>
                        <br>
                        <?php
                        $counts = [];
                        foreach ( $meta['counts'] as $post_type => $count ) {
                            $counts[] = $count . ' ' . $post_type;
                        }
                        echo esc_html( implode( ', ', $counts ) );
                        ?>
                    </td>
                    <td></td>
                </tr>
            <?php else : ?>
                <tr>
                    <td><?php esc_html_e( 'No snapshot has been taken yet. Nightly resets will do nothing until one exists.', 'dt-demo-reset' ); ?></td>
                    <td></td>
                </tr>
            <?php endif; ?>
            <tr>
                <td colspan="2">
                    <form method="post" style="display:inline-block;margin-right:10px;">
                        <?php wp_nonce_field( 'dt_demo_reset_snapshot', 'dt_demo_reset_nonce' ) ?>
                        <button class="button button-primary" type="submit" name="dt_demo_reset_take_snapshot" value="1">
                            <?php esc_html_e( 'Take Snapshot', 'dt-demo-reset' ); ?>
                        </button>
                    </form>
                    <?php if ( $meta ) : ?>
                        <form method="post" style="display:inline-block;">
                            <?php wp_nonce_field( 'dt_demo_reset_snapshot', 'dt_demo_reset_nonce' ) ?>
                            <button class="button" type="submit" name="dt_demo_reset_clear_snapshot" value="1">
                                <?php esc_html_e( 'Clear Snapshot', 'dt-demo-reset' ); ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            </tbody>
        </table>
        <br>
        <?php
    }

    public function right_column() {
        ?>
        <table class="widefat striped">
            <thead>
            <tr><th><?php esc_html_e( 'About Snapshots', 'dt-demo-reset' ); ?></th></tr>
            </thead>
            <tbody>
            <tr>
                <td>
                    <?php esc_html_e( 'A snapshot captures every contact, group, and connection currently on the site. Nightly (or on-demand) resets delete anything created since, and restore this exact snapshot in place.', 'dt-demo-reset' ); ?>
                </td>
            </tr>
            </tbody>
        </table>
        <br>
        <?php
    }
}

/**
 * Class DT_Demo_Reset_Tab_Schedule
 */
class DT_Demo_Reset_Tab_Schedule {

    public function content() {
        $this->process_form();
        ?>
        <div class="wrap">
            <div id="poststuff">
                <div id="post-body" class="metabox-holder columns-2">
                    <div id="post-body-content">
                        <?php $this->main_column() ?>
                    </div>
                    <div id="postbox-container-1" class="postbox-container">
                        <?php $this->right_column() ?>
                    </div>
                    <div id="postbox-container-2" class="postbox-container"></div>
                </div>
            </div>
        </div>
        <?php
    }

    public function process_form() {
        if ( ! isset( $_POST['dt_demo_reset_nonce'] ) ||
            ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['dt_demo_reset_nonce'] ) ), 'dt_demo_reset_schedule' ) ) {
            return;
        }

        $post_vars = dt_recursive_sanitize_array( $_POST );

        if ( isset( $post_vars['dt_demo_reset_run_now'] ) ) {
            $result = DT_Demo_Reset_Reset::run();
            if ( false === $result ) {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'Reset skipped - no snapshot has been taken yet.', 'dt-demo-reset' ) . '</p></div>';
            } else {
                echo '<div class="notice notice-success"><p>' .
                    esc_html( sprintf(
                        /* translators: 1: number of posts deleted, 2: number of posts restored, 3: number of posts recreated */
                        __( 'Reset complete. Deleted %1$d, restored %2$d, recreated %3$d.', 'dt-demo-reset' ),
                        $result['deleted_posts'],
                        $result['restored_posts'],
                        $result['recreated_posts']
                    ) ) . '</p></div>';
            }
            return;
        }

        if ( isset( $post_vars['dt_demo_reset_save_settings'] ) ) {
            DT_Demo_Reset_Cron::update_settings( [
                'enabled'        => ! empty( $post_vars['schedule_enabled'] ),
                'mode'           => ( 'interval' === ( $post_vars['schedule_mode'] ?? 'daily' ) ) ? 'interval' : 'daily',
                'time'           => preg_match( '/^\d{2}:\d{2}$/', $post_vars['schedule_time'] ?? '' ) ? $post_vars['schedule_time'] : '02:00',
                'interval_hours' => max( 1, (int) ( $post_vars['schedule_interval_hours'] ?? 6 ) ),
            ] );

            DT_Demo_Reset_Banner::update_settings( [
                'enabled' => ! empty( $post_vars['banner_enabled'] ),
                'message' => sanitize_text_field( $post_vars['banner_message'] ?? '' ),
            ] );

            echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'dt-demo-reset' ) . '</p></div>';
            return;
        }

        if ( isset( $post_vars['dt_demo_reset_regenerate_secret'] ) ) {
            DT_Demo_Reset_Endpoints::regenerate_secret();
            echo '<div class="notice notice-success"><p>' . esc_html__( 'REST trigger key regenerated - update any external cron job with the new URL below.', 'dt-demo-reset' ) . '</p></div>';
        }
    }

    public function main_column() {
        $schedule = DT_Demo_Reset_Cron::get_settings();
        $banner = DT_Demo_Reset_Banner::get_settings();
        $last_run = DT_Demo_Reset_Reset::get_last_run();
        $next_run = DT_Demo_Reset_Cron::next_scheduled();
        ?>
        <form method="post">
            <?php wp_nonce_field( 'dt_demo_reset_schedule', 'dt_demo_reset_nonce' ) ?>
            <table class="widefat striped">
                <thead><tr><th colspan="2"><?php esc_html_e( 'Reset Schedule', 'dt-demo-reset' ); ?></th></tr></thead>
                <tbody>
                <tr>
                    <td><?php esc_html_e( 'Enable scheduled reset', 'dt-demo-reset' ); ?></td>
                    <td><input type="checkbox" name="schedule_enabled" value="1" <?php checked( $schedule['enabled'] ); ?>></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Frequency', 'dt-demo-reset' ); ?></td>
                    <td>
                        <label>
                            <input type="radio" name="schedule_mode" value="daily" <?php checked( 'daily', $schedule['mode'] ); ?>>
                            <?php esc_html_e( 'Daily at', 'dt-demo-reset' ); ?>
                        </label>
                        <input type="time" name="schedule_time" value="<?php echo esc_attr( $schedule['time'] ); ?>">
                        <br>
                        <label>
                            <input type="radio" name="schedule_mode" value="interval" <?php checked( 'interval', $schedule['mode'] ); ?>>
                            <?php esc_html_e( 'Every', 'dt-demo-reset' ); ?>
                        </label>
                        <input type="number" min="1" name="schedule_interval_hours" value="<?php echo esc_attr( $schedule['interval_hours'] ); ?>" style="width:60px;">
                        <?php esc_html_e( 'hours', 'dt-demo-reset' ); ?>
                    </td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Last reset', 'dt-demo-reset' ); ?></td>
                    <td><?php echo $last_run ? esc_html( $last_run ) : esc_html__( 'Never', 'dt-demo-reset' ); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Next scheduled reset', 'dt-demo-reset' ); ?></td>
                    <td><?php echo $next_run ? esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_run ) ) ) : esc_html__( 'Not scheduled', 'dt-demo-reset' ); ?></td>
                </tr>
                </tbody>
            </table>
            <br>
            <table class="widefat striped">
                <thead><tr><th colspan="2"><?php esc_html_e( 'Demo Site Banner', 'dt-demo-reset' ); ?></th></tr></thead>
                <tbody>
                <tr>
                    <td><?php esc_html_e( 'Show demo site banner', 'dt-demo-reset' ); ?></td>
                    <td><input type="checkbox" name="banner_enabled" value="1" <?php checked( $banner['enabled'] ); ?>></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Custom message (optional)', 'dt-demo-reset' ); ?></td>
                    <td><input type="text" class="regular-text" name="banner_message" value="<?php echo esc_attr( $banner['message'] ); ?>" placeholder="<?php esc_attr_e( 'Leave blank to auto-generate from the schedule above', 'dt-demo-reset' ); ?>"></td>
                </tr>
                </tbody>
            </table>
            <br>
            <button class="button button-primary" type="submit" name="dt_demo_reset_save_settings" value="1">
                <?php esc_html_e( 'Save Settings', 'dt-demo-reset' ); ?>
            </button>
        </form>

        <br>
        <form method="post">
            <?php wp_nonce_field( 'dt_demo_reset_schedule', 'dt_demo_reset_nonce' ) ?>
            <button class="button" type="submit" name="dt_demo_reset_run_now" value="1"
                    onclick="return confirm('<?php echo esc_js( __( 'This will delete anything not in the current snapshot. Continue?', 'dt-demo-reset' ) ); ?>');">
                <?php esc_html_e( 'Run Reset Now', 'dt-demo-reset' ); ?>
            </button>
        </form>
        <br>
        <?php
    }

    public function right_column() {
        $url = add_query_arg( 'key', DT_Demo_Reset_Endpoints::get_secret(), rest_url( 'dt-demo-reset/v1/run' ) );
        ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Reliable Timing', 'dt-demo-reset' ); ?></th></tr></thead>
            <tbody>
            <tr>
                <td>
                    <?php esc_html_e( 'WP-Cron only runs when someone visits the site, so on a low-traffic demo the reset could fire a little late. For exact timing, point a real system cron (or an external uptime pinger) at this URL instead - it works whether or not the schedule above is enabled:', 'dt-demo-reset' ); ?>
                    <br><br>
                    <code style="word-break:break-all;">POST <?php echo esc_url( $url ); ?></code>
                    <br><br>
                    <form method="post">
                        <?php wp_nonce_field( 'dt_demo_reset_schedule', 'dt_demo_reset_nonce' ) ?>
                        <button class="button" type="submit" name="dt_demo_reset_regenerate_secret" value="1">
                            <?php esc_html_e( 'Regenerate Key', 'dt-demo-reset' ); ?>
                        </button>
                    </form>
                </td>
            </tr>
            </tbody>
        </table>
        <br>
        <?php
    }
}

/**
 * Class DT_Demo_Reset_Tab_Login_Message
 */
class DT_Demo_Reset_Tab_Login_Message {

    public function content() {
        $this->process_form();
        ?>
        <div class="wrap">
            <div id="poststuff">
                <div id="post-body" class="metabox-holder columns-2">
                    <div id="post-body-content">
                        <?php $this->main_column() ?>
                    </div>
                    <div id="postbox-container-1" class="postbox-container">
                        <?php $this->right_column() ?>
                    </div>
                    <div id="postbox-container-2" class="postbox-container"></div>
                </div>
            </div>
        </div>
        <?php
    }

    public function process_form() {
        if ( ! isset( $_POST['dt_demo_reset_nonce'] ) ||
            ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['dt_demo_reset_nonce'] ) ), 'dt_demo_reset_login_message' ) ) {
            return;
        }

        if ( ! isset( $_POST['dt_demo_reset_save_login_message'] ) ) {
            return;
        }

        DT_Demo_Reset_Login_Message::update_settings( [
            'enabled' => ! empty( $_POST['login_message_enabled'] ),
            'message' => isset( $_POST['login_message_text'] ) ? wp_kses_post( wp_unslash( $_POST['login_message_text'] ) ) : '',
        ] );

        echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'dt-demo-reset' ) . '</p></div>';
    }

    public function main_column() {
        $settings = DT_Demo_Reset_Login_Message::get_settings();
        ?>
        <form method="post">
            <?php wp_nonce_field( 'dt_demo_reset_login_message', 'dt_demo_reset_nonce' ) ?>
            <table class="widefat striped">
                <thead><tr><th colspan="2"><?php esc_html_e( 'Login Page Message', 'dt-demo-reset' ); ?></th></tr></thead>
                <tbody>
                <tr>
                    <td><?php esc_html_e( 'Show message on login pages', 'dt-demo-reset' ); ?></td>
                    <td><input type="checkbox" name="login_message_enabled" value="1" <?php checked( $settings['enabled'] ); ?>></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Message', 'dt-demo-reset' ); ?></td>
                    <td>
                        <textarea name="login_message_text" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Demo login: demo@example.com / Demo123!', 'dt-demo-reset' ); ?>"><?php echo esc_textarea( $settings['message'] ); ?></textarea>
                    </td>
                </tr>
                </tbody>
            </table>
            <br>
            <button class="button button-primary" type="submit" name="dt_demo_reset_save_login_message" value="1">
                <?php esc_html_e( 'Save Settings', 'dt-demo-reset' ); ?>
            </button>
        </form>
        <br>
        <?php
    }

    public function right_column() {
        ?>
        <table class="widefat striped">
            <thead><tr><th><?php esc_html_e( 'Where This Shows', 'dt-demo-reset' ); ?></th></tr></thead>
            <tbody>
            <tr>
                <td>
                    <?php esc_html_e( 'This message appears below the "Login" heading and above the form, on both the standard WordPress login page (wp-login.php) and the Disciple.Tools theme\'s own login page. Useful for showing visitors the demo account credentials to log in with. Basic HTML (bold, line breaks, links) is allowed.', 'dt-demo-reset' ); ?>
                </td>
            </tr>
            </tbody>
        </table>
        <br>
        <?php
    }
}
