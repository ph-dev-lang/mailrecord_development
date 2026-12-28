<?php
/**
 * MailRecord Main Plugin Controller
 *
 * Initializes MailRecord components.
 *
 * @package MailRecord
 */

namespace MailRecord\Core;

if (!defined('ABSPATH')) {
    exit;
}

class Plugin
{
    /**
     * Initialize the MailRecord plugin.
     *
     * @return void
     */
    public static function init()
    {
        $plugin = new self();
        $plugin->run();
    }

    /**
     * Start the plugin components.
     *
     * @return void
     */
    public function run()
    {
        // Database upgrade is important for the other components.
        $this->register_component('\\MailRecord\\Database\\Upgrader', 'maybe_upgrade');

        // Register privacy and retention features.
        $this->register_component('\\MailRecord\\Privacy\\RetentionManager', 'register');
        $this->register_component('\\MailRecord\\Privacy\\PrivacyController', 'register');

        // Register email logging and supported form integrations.
        $this->register_component('\\MailRecord\\Email\\EmailService', 'register');
        $this->register_component('\\MailRecord\\Integrations\\IntegrationManager', 'register');

        // Admin-only components.
        if (is_admin()) {
            $admin_components = array(
                array('\\MailRecord\\Admin\\ExportController', 'register'),
                array('\\MailRecord\\Admin\\AdminActionController', 'register'),
                array('\\MailRecord\\Admin\\AdminNoticeController', 'register'),
                array('\\MailRecord\\Admin\\AdminAssetsController', 'register'),
                array('\\MailRecord\\Admin\\SettingsController', 'register'),
                array('\\MailRecord\\Admin\\AdminMenu', 'register'),
            );

            foreach ($admin_components as $component) {
                $this->register_component($component[0], $component[1]);
            }
        }
    }

    /**
     * Register a component safely so one component error does not stop others.
     *
     * @param string $class_name Component class name.
     * @param string $method_name Registration method.
     * @return bool Whether registration completed successfully.
     */
    private function register_component($class_name, $method_name)
    {
        if (!is_callable(array($class_name, $method_name))) {
            $this->log_component_error($class_name, 'registration method unavailable');
            return false;
        }

        try {
            call_user_func(array($class_name, $method_name));
        } catch (\Throwable $exception) {
            // Do not expose exception details to site visitors or the admin UI.
            $this->log_component_error($class_name, 'registration failed');
            return false;
        }

        return true;
    }

    /**
     * Log a generic component error only when WordPress debug logging is enabled.
     *
     * @param string $class_name Component class name.
     * @param string $message Generic error message.
     * @return void
     */
    private function log_component_error($class_name, $message)
    {
        if (defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) {
            error_log(
                'MailRecord: ' . sanitize_text_field($class_name) . ' - ' . sanitize_text_field($message)
            );
        }
    }
}