<?php
/**
 * Plugin Name: MailRecord
 * Description: A WordPress form submission and email activity logging plugin.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: MailRecord
 * Text Domain: mailrecord
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * MailRecord version.
 */
if (!defined('MAILRECORD_VERSION')) {
    define('MAILRECORD_VERSION', '1.0.0');
}

// Confirm the WordPress plugin path helpers are available before using them.
if (!function_exists('plugin_dir_path') || !function_exists('plugin_dir_url')) {
    return;
}

/**
 * MailRecord directory path.
 */
if (!defined('MAILRECORD_PATH')) {
    define('MAILRECORD_PATH', plugin_dir_path(__FILE__));
}

/**
 * MailRecord directory URL.
 */
if (!defined('MAILRECORD_URL')) {
    define('MAILRECORD_URL', plugin_dir_url(__FILE__));
}

/**
 * Load the class autoloader.
 */
$autoloader_path = MAILRECORD_PATH . 'includes/Core/Autoloader.php';
if (!is_file($autoloader_path)) {
    if (defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) {
        error_log('MailRecord: Autoloader file is missing.');
    }
    return;
}
require_once $autoloader_path;

/**
 * Register the class autoloader.
 */
if (class_exists('\MailRecord\Core\Autoloader')) {
    \MailRecord\Core\Autoloader::register();
} else {
    if (defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) {
        error_log('MailRecord: Autoloader class could not be loaded.');
    }
    return;
}

/**
 * Register the database installation callback.
 */
if (function_exists('register_activation_hook')) {
    register_activation_hook(
        __FILE__,
        array('\MailRecord\Database\Installer', 'install')
    );
}

/**
 * Remove scheduled events when MailRecord is deactivated.
 */
if (function_exists('register_deactivation_hook')) {
    register_deactivation_hook(
        __FILE__,
        array('\MailRecord\Privacy\RetentionManager', 'unschedule')
    );
}

/**
 * Initialize MailRecord after active plugins load.
 */
if (function_exists('add_action')) {
    add_action(
        'plugins_loaded',
        array('\MailRecord\Core\Plugin', 'init')
    );
}