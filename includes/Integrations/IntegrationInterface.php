<?php
/**
 * MailRecord Integration Interface
 *
 * Defines the required structure for form integrations.
 * Integrations must validate their own hook input and must not interrupt
 * the form plugin when MailRecord recording fails.
 *
 * @package MailRecord
 */

namespace MailRecord\Integrations;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Common interface for all MailRecord form integrations.
 *
 * Compatibility note: intentionally does not declare PHP return types,
 * so existing third-party adapters using this interface are not broken.
 */
interface IntegrationInterface
{
    /**
     * Get the unique integration identifier.
     *
     * The slug should be a lowercase identifier such as contact-form-7 or metform.
     *
     * @return string
     */
    public function get_slug();

    /**
     * Get the integration display name.
     *
     * @return string
     */
    public function get_name();

    /**
     * Check whether the supported form plugin is available.
     *
     * Implementations should return false if the plugin is not loaded or
     * required hooks/functions are unavailable.
     *
     * @return bool
     */
    public function is_available();

    /**
     * Register the integration's WordPress hooks.
     *
     * Implementations should validate hook arguments and fail gracefully.
     * This method should not perform submission capture immediately.
     *
     * @return void
     */
    public function register_hooks();
}