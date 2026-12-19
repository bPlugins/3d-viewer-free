<?php


/*
 * Plugin Name: 3D Viewer - 3D Model Viewer & 3D Product Viewer with AR for WooCommerce
 * Plugin URI:  https://bplugins.com/products/3d-viewer/
 * Description: Display interactive 3D models. Upload GLB, glTF, OBJ, 3DS, STL, FBX, DAE, WRL, 3MF and STEP (.step, .stp); the Advanced viewer also opens PLY, OFF, 3DM, AMF, IFC, BREP, IGES, FCSTD and BIM from a URL.
 * Version: 2.1.4
 * Author: bPlugins
 * Author URI: https://bplugins.com
 * Requires PHP: 7.4
 * Requires at least: 6.5
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: 3d-viewer
 * Domain Path:  /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether 3D Viewer Premium is active (in any folder; its main file name never changes).
 * Free then stays idle whatever the load order, so Premium always runs and free never deactivates it.
 */
function bp3d_premium_is_active(): bool
{
    $plugins = (array) get_option('active_plugins', []);
    if (is_multisite()) {
        $plugins = array_merge($plugins, array_keys((array) get_site_option('active_sitewide_plugins', [])));
    }
    foreach ($plugins as $plugin) {
        // The active list only, like is_plugin_active(): no path outside this plugin's folder.
        if (is_string($plugin) && basename($plugin) === '3d-viewer-premium.php') {
            return true;
        }
    }
    return false;
}

/**
 * Flag a single, explicit activation so the next admin page can open the guided setup once.
 * Bulk, network-wide, WP-CLI, AJAX and REST activations never redirect; the flag holds the activation time.
 */
function bp3d_flag_onboarding_redirect($network_wide = false)
{
    // The bulk menu below the plugins table posts its choice as action2.
    $bulk = false;
    foreach (['action', 'action2'] as $bp3d_key) {
        // phpcs:ignore WordPress.Security.NonceVerification -- Read-only check; WordPress verified the activation request.
        $bulk = $bulk || (isset($_REQUEST[$bp3d_key]) && in_array(sanitize_key(wp_unslash($_REQUEST[$bp3d_key])), ['activate-selected', 'activate-multi'], true));
    }
    $rest = defined('REST_REQUEST') && REST_REQUEST;
    if ($network_wide || $bulk || $rest || (defined('WP_CLI') && WP_CLI) || wp_doing_ajax() || bp3d_premium_is_active()) {
        return;
    }
    update_option('bp3d_onboarding_redirect', time(), false);
}
register_activation_hook(__FILE__, 'bp3d_flag_onboarding_redirect');

// 3D Viewer Premium provides everything; stay idle and never deactivate it.
if (!function_exists('bp3d_fs') && !bp3d_premium_is_active()) {

    if (file_exists(dirname(__FILE__) . '/vendor/autoload.php')) {
        require_once(dirname(__FILE__) . '/vendor/autoload.php');
    }
    if (file_exists(dirname(__FILE__) . '/inc/admin.php')) {
        require_once(dirname(__FILE__) . '/inc/admin.php');
    }

    // Fixed even with WP_DEBUG: asset versions add the file's mtime or build hash, so a changed file still busts the cache.
    define('BP3D_VERSION', '2.1.4');

    defined('BP3D_DIR') or define('BP3D_DIR', plugin_dir_url(__FILE__));
    defined('BP3D_PATH') or define('BP3D_PATH', plugin_dir_path(__FILE__));
    defined('BP3D__FILE__') or define('BP3D__FILE__', __FILE__);
    define('BP3D_IMPORT_VER', '1.0.0');


    // Create a helper function for easy SDK access.
    function bp3d_fs()
    {
        global $bp3d_fs;

        if (!isset($bp3d_fs)) {
            // Include Freemius SDK.
            // SDK is auto-loaded through composer
            $bp3d_fs = fs_dynamic_init(array(
                'id' => '8795',
                'slug' => '3d-viewer',
                'type' => 'plugin',
                'public_key' => 'pk_5e6ce3f226c86e3b975b59ed84d6a',
                'is_premium' => false,
                // Off: Freemius's affiliate notice shows on every admin page and its page calls api.freemius.com without opt-in.
                'has_affiliation' => false,
                'menu' => array(
                    'slug' => 'edit.php?post_type=bp3d-model-viewer',
                    'first-path' => 'edit.php?post_type=bp3d-model-viewer&page=3d-viewer',
                    'support' => false,
                    'affiliation' => false,
                    'contact' => false,
                    // Help & Demos has the Pricing tab; Freemius's own page loads remote scripts.
                    'pricing' => false,
                ),
            ));
        }

        return $bp3d_fs;
    }

    // Init Freemius.
    bp3d_fs();
    // Freemius's own pricing page loads remote checkout scripts. A custom pricing URL stops Freemius from
    // registering that page and sends its links to the Help & Demos Pricing tab instead.
    bp3d_fs()->add_filter('pricing_url', function () {
        return admin_url('edit.php?post_type=bp3d-model-viewer&page=3d-viewer#/pricing');
    });
    bp3d_fs()->add_filter('is_pricing_page_visible', '__return_false');
    // No Freemius promo notices across wp-admin.
    bp3d_fs()->add_filter('show_affiliate_program_notice', '__return_false');
    bp3d_fs()->add_filter('show_trial', '__return_false');
    // Own icon for the opt-in screen: without it Freemius downloads one on localhost sites.
    bp3d_fs()->add_filter('plugin_icon', function () {
        return BP3D_PATH . 'admin/images/onboarding/logo-mark.png';
    });
    // Without opt-in, a submitted deactivation reason is sent on delete (with name and email unless anonymous); ask only opted-in admins.
    bp3d_fs()->add_filter('show_deactivation_feedback_form', function () {
        return bp3d_fs()->is_registered() && !Freemius::is_deactivation_snoozed();
    });
    bp3d_fs()->add_filter('default_to_anonymous_feedback', '__return_true');
    // Activation output or errors land on plugins.php?error=…; redirecting to the opt-in would hide that message.
    // Freemius redirects on every activation; ours redirects on the first one only.
    bp3d_fs()->add_filter('redirect_on_activation', function ($redirect) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the page WordPress redirected to.
        if (isset($_GET['error']) && 'plugins.php' === ($GLOBALS['pagenow'] ?? '')) {
            return false;
        }
        if (get_option('bp3d_fs_activation_redirected')) {
            return false;
        }
        update_option('bp3d_fs_activation_redirected', 1, false);
        return $redirect;
    });
    // Freemius forgets "Skip" when the same version is reactivated; keep the admin's earlier answer.
    $bp3d_activate_hook = 'activate_' . plugin_basename(__FILE__);
    add_action($bp3d_activate_hook, function ($network_wide = false) {
        $GLOBALS['bp3d_fs_skipped_before'] = !$network_wide && bp3d_fs()->is_anonymous();
        // An install that already answered the opt-in counts as activated before.
        if (bp3d_fs()->is_registered() || bp3d_fs()->is_anonymous()) {
            update_option('bp3d_fs_activation_redirected', 1, false);
        }
    }, 5);
    add_action($bp3d_activate_hook, function () {
        if (!empty($GLOBALS['bp3d_fs_skipped_before']) && !bp3d_fs()->is_registered() && !bp3d_fs()->is_anonymous()) {
            bp3d_fs()->skip_connection();
        }
    }, 20);
    // Signal that SDK was initiated.
    do_action('bp3d_fs_loaded');

    // Never ship a root uninstall.php: WordPress would run it instead of Freemius' uninstall hook.
    bp3d_fs()->add_action('after_uninstall', function () {
        require_once BP3D_PATH . 'inc/uninstall.php';
    });


    // External files Inclusion
    if (file_exists(BP3D_PATH . 'vendor/codestar-framework/codestar-framework.php')) {
        require_once BP3D_PATH . 'vendor/codestar-framework/codestar-framework.php';
    }
    // bfields, the new admin interface (inc/Base/AdminUi.php picks it or Codestar per screen).
    if (file_exists(__DIR__ . '/vendor/bfields/php/bootstrap.php')) {
        require_once __DIR__ . '/vendor/bfields/php/bootstrap.php';
    }


    class BP3D
    {
        protected static $instance = null;

        public static function get_instance()
        {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public function __construct()
        {
            $init_file = BP3D_PATH . 'inc/Init.php';
            if (file_exists($init_file)) {
                require_once($init_file);
            }
            if (class_exists('BP3D\\Init')) {
                \BP3D\Init::instance()->init();
            }
            add_action('plugins_loaded', array($this, 'plugins_loaded'));
            add_action('init', [$this, 'load_plugin_textdomain']);
        }

        public function load_plugin_textdomain()
        {
            // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- bundled /languages files.
            load_plugin_textdomain('3d-viewer', false, dirname(plugin_basename(__FILE__)) . '/languages');
        }

        function plugins_loaded()
        {
            if (class_exists('BP3D\\Init')) {
                \BP3D\Init::register_post_type();
            }
        }
    }
    BP3D::get_instance();


}


