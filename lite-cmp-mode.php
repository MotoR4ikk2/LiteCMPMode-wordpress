<?php
/**
 * Plugin Name:  LiteCMPMode
 * Plugin URI:   https://github.com/MotoR4ikk2/LiteCMPMode-wordpress/
 * Description:  Lightweight Consent Management Platform with Google Consent Mode v2. Compatible with GTM4WP, WPML and LiteSpeed Cache.
 * Version:      1.3.6
 * Author:       Andriy Plyuta
 * License:      GPL-2.0+
 * Text Domain:  lite-cmp-mode
 * Domain Path:  /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'LITECMP_VERSION',    '1.3.6' );
define( 'LITECMP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LITECMP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LITECMP_COOKIE',     'lite_cmp_consent' );

class LiteCMPMode {

    public function __construct() {
        // Переклади
        add_action( 'after_setup_theme', [ $this, 'load_textdomain' ] );
        add_action( 'plugins_loaded',    [ $this, 'reload_textdomain_for_wpml' ], 100 );
        add_action( 'wpml_loaded',       [ $this, 'reload_textdomain_for_wpml' ] );

        // Consent default — ДО GTM4WP (priority 20)
        // ВАЖЛИВО: при LiteSpeed Cache PHP не виконується для закешованих сторінок,
        // тому consent default ЗАВЖДИ виводимо як denied — JS оновить після читання cookie.
        add_action( 'wp_head',            [ $this, 'output_consent_default' ], 1 );

        // Стилі та скрипти
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );

        // Банер у footer
        // ВАЖЛИВО для LiteSpeed: НЕ перевіряємо cookie в PHP —
        // рендеримо ОБИДВА банери завжди, JS сам вирішить який показати.
        add_action( 'wp_footer',          [ $this, 'render_banner' ] );

        // AJAX
        add_action( 'wp_ajax_nopriv_litecmp_save_consent', [ $this, 'ajax_save_consent' ] );
        add_action( 'wp_ajax_litecmp_save_consent',        [ $this, 'ajax_save_consent' ] );

        // LiteSpeed Cache — виключаємо AJAX endpoint з кешу
        add_filter( 'litespeed_is_not_cacheable', [ $this, 'litespeed_nocache_ajax' ] );

        register_activation_hook( __FILE__, [ $this, 'on_activate' ] );
        register_deactivation_hook( __FILE__, [ $this, 'on_deactivate' ] );
    }

    // -------------------------------------------------------------------------
    // Переклади
    // -------------------------------------------------------------------------
    public function load_textdomain() {
        load_plugin_textdomain(
            'lite-cmp-mode',
            false,
            dirname( plugin_basename( __FILE__ ) ) . '/languages'
        );
    }

    public function reload_textdomain_for_wpml() {
        $wpml_lang = apply_filters( 'wpml_current_language', null );
        $wp_locale = get_locale();

        $candidates = array_unique( array_filter( [ $wp_locale, $wpml_lang ] ) );

        unload_textdomain( 'lite-cmp-mode' );

        $loaded = false;
        foreach ( $candidates as $locale ) {
            $mofile = LITECMP_PLUGIN_DIR . 'languages/lite-cmp-mode-' . $locale . '.mo';
            if ( file_exists( $mofile ) ) {
                load_textdomain( 'lite-cmp-mode', $mofile );
                $loaded = true;
                break;
            }
        }

        if ( ! $loaded ) {
            load_plugin_textdomain( 'lite-cmp-mode', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
        }
    }

    // -------------------------------------------------------------------------
    // Consent Mode v2 — DEFAULT
    // При LiteSpeed Cache PHP не виконується для закешованих сторінок,
    // тому ЗАВЖДИ виводимо denied + wait_for_update.
    // JS прочитає cookie і зробить 'update' якщо згода вже є.
    // -------------------------------------------------------------------------
    public function output_consent_default() {
        ?>
<script>
/* LiteCMPMode v<?= LITECMP_VERSION ?> — Consent Mode v2 default (cache-safe) */
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent','default',{
    'ad_storage':              'denied',
    'ad_user_data':            'denied',
    'ad_personalization':      'denied',
    'analytics_storage':       'denied',
    'functionality_storage':   'denied',
    'personalization_storage': 'denied',
    'security_storage':        'granted',
    'wait_for_update':         500
});
</script>
        <?php
    }

    // -------------------------------------------------------------------------
    // Підключення CSS та JS
    // -------------------------------------------------------------------------
    public function enqueue_assets() {
        if ( is_admin() ) return;

        wp_enqueue_style(
            'lite-cmp-mode',
            LITECMP_PLUGIN_URL . 'assets/lite-cmp-mode.css',
            [],
            LITECMP_VERSION
        );

        wp_enqueue_script(
            'lite-cmp-mode',
            LITECMP_PLUGIN_URL . 'assets/lite-cmp-mode.js',
            [],
            LITECMP_VERSION,
            true
        );

        // Передаємо в JS:
        // - wpmlLang: поточна мова WPML ('uk', 'en' тощо) — JS визначить який банер показати
        // - Nonce НЕ кешується LiteSpeed бо знаходиться в inline скрипті після wp_footer
        wp_localize_script( 'lite-cmp-mode', 'liteCmpData', [
            'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'litecmp_nonce' ),
            'wpmlLang' => apply_filters( 'wpml_current_language', get_locale() ),
            'i18n'     => [
                'error' => __( 'Failed to save cookie preferences. Please try again.', 'lite-cmp-mode' ),
            ],
        ] );
    }

    // -------------------------------------------------------------------------
    // HTML банерів
    // ВАЖЛИВО: НЕ перевіряємо cookie тут — рендеримо ОБИДВА банери в HTML завжди.
    // Обидва приховані через CSS (display:none).
    // JS прочитає cookie браузера і вирішить:
    //   - якщо cookie є → нічого не показує, робить consent update
    //   - якщо cookie немає → показує потрібний банер залежно від мови
    // Це єдиний спосіб коректно працювати з LiteSpeed Cache.
    // -------------------------------------------------------------------------
    public function render_banner() {
        $privacy_url = get_privacy_policy_url() ?: '/privacy-policy/';
        ?>

<!-- LiteCMPMode banners — visibility controlled by JS (LiteSpeed Cache safe) -->

<!-- БАНЕР 1: Повний (для не-UA користувачів / GDPR) -->
<div id="litecmp-banner" role="dialog" aria-modal="true"
     aria-label="<?php esc_attr_e( 'Cookie Consent Management', 'lite-cmp-mode' ); ?>"
     style="display:none">
    <div class="litecmp-overlay"></div>
    <div class="litecmp-box">
        <div class="litecmp-body">
            <p class="litecmp-title">
                🍪 <?php esc_html_e( 'We use cookies', 'lite-cmp-mode' ); ?>
            </p>
            <p class="litecmp-text">
                <?php esc_html_e( 'This website uses cookies to ensure proper store operation, analytics, and advertising personalization.', 'lite-cmp-mode' ); ?>
                <a href="<?php echo esc_url( $privacy_url ); ?>" target="_blank" rel="noopener">
                    <?php esc_html_e( 'Learn more', 'lite-cmp-mode' ); ?>
                </a>
            </p>
            <div id="litecmp-settings" hidden>
                <div class="litecmp-option">
                    <label>
                        <input type="checkbox" checked disabled>
                        <span>
                            <strong><?php esc_html_e( 'Necessary', 'lite-cmp-mode' ); ?></strong>
                            <small><?php esc_html_e( 'Always active. Cart, session, security.', 'lite-cmp-mode' ); ?></small>
                        </span>
                    </label>
                </div>
                <div class="litecmp-option">
                    <label>
                        <input type="checkbox" id="litecmp-analytics">
                        <span>
                            <strong><?php esc_html_e( 'Analytics', 'lite-cmp-mode' ); ?></strong>
                            <small><?php esc_html_e( 'Google Analytics — visitor statistics.', 'lite-cmp-mode' ); ?></small>
                        </span>
                    </label>
                </div>
                <div class="litecmp-option">
                    <label>
                        <input type="checkbox" id="litecmp-marketing">
                        <span>
                            <strong><?php esc_html_e( 'Marketing', 'lite-cmp-mode' ); ?></strong>
                            <small><?php esc_html_e( 'Google Ads, Facebook Pixel — personalized advertising.', 'lite-cmp-mode' ); ?></small>
                        </span>
                    </label>
                </div>
                <div class="litecmp-option">
                    <label>
                        <input type="checkbox" id="litecmp-functional">
                        <span>
                            <strong><?php esc_html_e( 'Functional', 'lite-cmp-mode' ); ?></strong>
                            <small><?php esc_html_e( 'Live chats, maps, saved preferences.', 'lite-cmp-mode' ); ?></small>
                        </span>
                    </label>
                </div>
            </div>
        </div>
        <div class="litecmp-footer">
            <button id="litecmp-customize" class="litecmp-btn litecmp-btn--secondary">
                <?php esc_html_e( 'Customize', 'lite-cmp-mode' ); ?>
            </button>
            <button id="litecmp-save-settings" class="litecmp-btn litecmp-btn--secondary" hidden>
                <?php esc_html_e( 'Save preferences', 'lite-cmp-mode' ); ?>
            </button>
            <button id="litecmp-reject" class="litecmp-btn litecmp-btn--secondary">
                <?php esc_html_e( 'Reject optional', 'lite-cmp-mode' ); ?>
            </button>
            <button id="litecmp-accept-all" class="litecmp-btn litecmp-btn--primary">
                <?php esc_html_e( 'Accept all', 'lite-cmp-mode' ); ?>
            </button>
        </div>
    </div>
</div>

<!-- БАНЕР 2: Простий (для UA / інформаційний) -->
<div id="litecmp-banner-simple" class="litecmp-simple" role="alert" style="display:none">
    <div class="litecmp-box">
        <div class="litecmp-body">
            <p class="litecmp-text">
                🍪 <?php esc_html_e( 'Ми використовуємо файли cookie, щоб забезпечити найкращий досвід на нашому сайті.', 'lite-cmp-mode' ); ?>
                <a href="<?php echo esc_url( $privacy_url ); ?>" target="_blank" rel="noopener">
                    <?php esc_html_e( 'Детальніше', 'lite-cmp-mode' ); ?>
                </a>
            </p>
        </div>
        <div class="litecmp-footer">
            <button id="litecmp-accept-simple" class="litecmp-btn litecmp-btn--primary">
                <?php esc_html_e( 'Гаразд, зрозуміло', 'lite-cmp-mode' ); ?>
            </button>
        </div>
    </div>
</div>
        <?php
    }

    // -------------------------------------------------------------------------
    // LiteSpeed Cache — не кешуємо AJAX запити плагіна
    // -------------------------------------------------------------------------
    public function litespeed_nocache_ajax( $not_cacheable ) {
        if ( isset( $_POST['action'] ) && $_POST['action'] === 'litecmp_save_consent' ) {
            return true;
        }
        return $not_cacheable;
    }

    // -------------------------------------------------------------------------
    // AJAX — зберігаємо вибір
    // -------------------------------------------------------------------------
    public function ajax_save_consent() {
        check_ajax_referer( 'litecmp_nonce', 'nonce' );

        $consent = [
            'necessary'  => true,
            'analytics'  => filter_var( $_POST['analytics']  ?? false, FILTER_VALIDATE_BOOLEAN ),
            'marketing'  => filter_var( $_POST['marketing']  ?? false, FILTER_VALIDATE_BOOLEAN ),
            'functional' => filter_var( $_POST['functional'] ?? false, FILTER_VALIDATE_BOOLEAN ),
            'timestamp'  => time(),
            'version'    => LITECMP_VERSION,
        ];

        setcookie(
            LITECMP_COOKIE,
            wp_json_encode( $consent ),
            [
                'expires'  => time() + YEAR_IN_SECONDS,
                'path'     => '/',
                'secure'   => is_ssl(),
                'httponly' => false,
                'samesite' => 'Lax',
            ]
        );

        wp_send_json_success( $consent );
    }

    // -------------------------------------------------------------------------
    // Хелпер — читаємо збережену згоду (використовується лише для consent default)
    // -------------------------------------------------------------------------
    private function get_stored_consent() {
        if ( ! isset( $_COOKIE[ LITECMP_COOKIE ] ) ) return null;

        $decoded = json_decode( stripslashes( $_COOKIE[ LITECMP_COOKIE ] ), true );
        return is_array( $decoded ) && ! empty( $decoded['timestamp'] ) ? $decoded : null;
    }

    public function on_activate() {
        add_option( 'litecmp_version', LITECMP_VERSION );
    }

    public function on_deactivate() {}
}

new LiteCMPMode();