<?php
/**
 * MailRecord Integration Manager
 *
 * Discovers and initializes supported form integrations.
 *
 * @package MailRecord
 */

namespace MailRecord\Integrations;

if (!defined('ABSPATH')) {
    exit;
}

class IntegrationManager
{

    /**
     * Prevent duplicate integration registration.
     *
     * @var bool
     */
    private static $registered = false;

    /**
     * Successfully registered integrations.
     *
     * @var array
     */
    private static $active_integrations = array();

    /**
     * Register all available integrations.
     *
     * @return void
     */
    public static function register()
    {

        // Prevent integrations from being registered twice.
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        // Get the available adapter classes.
        $adapter_classes = self::get_adapter_classes();

        foreach ($adapter_classes as $adapter_slug => $adapter_class) {

            // Make sure the class name is valid.
            if (
                !is_string($adapter_class) ||
                !class_exists($adapter_class)
            ) {
                continue;
            }

            // Make sure the adapter follows our interface.
            if (
                !is_subclass_of(
                    $adapter_class,
                    IntegrationInterface::class
                )
            ) {

                do_action(
                    'mailrecord_integration_error',
                    $adapter_slug,
                    'invalid_interface'
                );

                continue;
            }

            try {

                // Create the integration object.
                $integration = new $adapter_class();

                // Check whether the form plugin is available.
                if (!$integration->is_available()) {
                    continue;
                }

                // Get and validate the integration identifier.
                $slug = $integration->get_slug();

                if (
                    !is_string($slug) ||
                    '' === sanitize_key($slug)
                ) {
                    continue;
                }

                $slug = sanitize_key($slug);

                // Skip built-in integrations disabled in MailRecord settings.
                if (!self::is_enabled($slug)) {
                    continue;
                }

                // Prevent duplicate registration.
                if (
                    isset(self::$active_integrations[$slug])
                ) {
                    continue;
                }

                // Register the integration's WordPress hooks.
                $integration->register_hooks();

                // Store the successfully registered integration.
                self::$active_integrations[$slug] = $integration;

            } catch (\Throwable $error) {

                // Report an integration initialization error.
                do_action(
                    'mailrecord_integration_error',
                    $adapter_slug,
                    $error
                );
            }
        }

        // Notify other components that integration registration finished.
        do_action(
            'mailrecord_integrations_registered',
            self::get_registered_integrations()
        );
    }

    /**
     * Determine whether a built-in integration is enabled.
     * Custom integrations default to enabled so existing third-party
     * integrations registered through the filter are not disabled.
     *
     * @param string $slug Integration identifier.
     * @return bool
     */
    private static function is_enabled($slug)
    {

        $built_in_slugs = array(
            'contact-form-7',
            'metform',
        );

        // Custom integrations remain enabled unless their own code opts out.
        if (!in_array($slug, $built_in_slugs, true)) {
            return true;
        }

        $enabled_integrations = get_option(
            'mailrecord_enabled_integrations',
            $built_in_slugs
        );

        if (!is_array($enabled_integrations)) {
            $enabled_integrations = $built_in_slugs;
        }

        $normalized_integrations = array();

        foreach ($enabled_integrations as $enabled_slug) {

            if (!is_string($enabled_slug)) {
                continue;
            }

            $normalized_integrations[] = sanitize_key($enabled_slug);
        }

        return in_array(
            $slug,
            $normalized_integrations,
            true
        );
    }

    /**
     * Get the supported integration adapter classes.
     *
     * @return array
     */
    private static function get_adapter_classes()
    {

        $adapter_classes = array(

            'contact-form-7' =>
                '\MailRecord\Integrations\ContactForm7\Adapter',

            'metform' =>
                '\MailRecord\Integrations\MetForm\Adapter',

        );

        /**
         * Allow additional integrations to be registered.
         *
         * @param array $adapter_classes Integration classes.
         */
        $adapter_classes = apply_filters(
            'mailrecord_integration_classes',
            $adapter_classes
        );

        if (!is_array($adapter_classes)) {
            return array();
        }

        return $adapter_classes;
    }

    /**
     * Get the successfully registered integrations.
     *
     * @return array
     */
    public static function get_registered_integrations()
    {

        return self::$active_integrations;
    }

    /**
     * Check whether an integration is registered.
     *
     * @param string $slug Integration identifier.
     * @return bool
     */
    public static function is_registered($slug)
    {

        $slug = sanitize_key((string) $slug);

        return isset(
            self::$active_integrations[$slug]
        );
    }
}