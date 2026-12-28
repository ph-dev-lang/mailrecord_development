<?php
/**
 * MailRecord Settings Controller.
 *
 * Displays and saves MailRecord privacy, retention, and integration settings.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class SettingsController
{
    const DEFAULT_RETENTION_DAYS = 90;
    const MIN_RETENTION_DAYS = 1;
    const MAX_RETENTION_DAYS = 3650;
    const MAX_EXCLUSION_INPUT_LENGTH = 10000;
    const MAX_EXCLUDED_FIELDS = 100;
    const MAX_FIELD_NAME_LENGTH = 100;

    /**
     * Built-in integrations supported by the settings page.
     *
     * @return array
     */
    private static function get_supported_integrations()
    {
        return array(
            'contact-form-7' => 'Contact Form 7',
            'metform' => 'MetForm',
        );
    }

    /**
     * Get saved enabled integrations, falling back to defaults.
     *
     * @return array
     */
    private static function get_enabled_integrations()
    {
        $default = array_keys(self::get_supported_integrations());
        $saved = get_option('mailrecord_enabled_integrations', $default);

        if (!is_array($saved)) {
            return $default;
        }

        return array_values(
            array_intersect(
                $default,
                array_map('sanitize_key', $saved)
            )
        );
    }

    /**
     * Register settings form submission handling.
     *
     * @return void
     */
    public static function register()
    {
        add_action(
            'admin_post_mailrecord_save_settings',
            array(__CLASS__, 'save')
        );
    }

    /**
     * Render the MailRecord settings page.
     *
     * @return void
     */
    public function render()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__(
                    'You do not have permission to access this page.',
                    'mailrecord'
                )
            );
        }

        $retention_days = get_option(
            'mailrecord_retention_days',
            self::DEFAULT_RETENTION_DAYS
        );

        if (
            !is_numeric($retention_days) ||
            (int) $retention_days < self::MIN_RETENTION_DAYS ||
            (int) $retention_days > self::MAX_RETENTION_DAYS
        ) {
            $retention_days = self::DEFAULT_RETENTION_DAYS;
        } else {
            $retention_days = (int) $retention_days;
        }

        $excluded_fields = get_option('mailrecord_excluded_fields', array());

        if (!is_array($excluded_fields)) {
            $excluded_fields = array();
        }

        $excluded_fields = array_slice(
            array_filter($excluded_fields, 'is_scalar'),
            0,
            self::MAX_EXCLUDED_FIELDS
        );

        $excluded_fields_text = implode(
            "\n",
            array_map('strval', $excluded_fields)
        );

        $enabled_integrations = self::get_enabled_integrations();
        $supported_integrations = self::get_supported_integrations();

        echo '<div class="wrap mailrecord-settings">';
        echo '<h1>' . esc_html__('MailRecord Settings', 'mailrecord') . '</h1>';
        echo '<p>' . esc_html__(
            'Configure data retention, privacy, and form integration options for MailRecord.',
            'mailrecord'
        ) . '</p>';

        if (
            isset($_GET['mailrecord_updated']) &&
            is_scalar($_GET['mailrecord_updated']) &&
            '1' === sanitize_text_field(wp_unslash($_GET['mailrecord_updated']))
        ) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            esc_html_e(
                'Your MailRecord settings have been saved successfully.',
                'mailrecord'
            );
            echo '</p></div>';
        }

        if (
            isset($_GET['mailrecord_settings_error']) &&
            is_scalar($_GET['mailrecord_settings_error']) &&
            '1' === sanitize_text_field(wp_unslash($_GET['mailrecord_settings_error']))
        ) {
            echo '<div class="notice notice-error"><p>';
            esc_html_e(
                'Some settings were invalid. Valid settings were saved; please review the values and try again.',
                'mailrecord'
            );
            echo '</p></div>';
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mailrecord_save_settings">';
        wp_nonce_field('mailrecord_save_settings', 'mailrecord_settings_nonce');

        // Retention settings.
        echo '<h2>' . esc_html__('Data Retention', 'mailrecord') . '</h2>';
        echo '<table class="form-table" role="presentation"><tr>';
        echo '<th scope="row"><label for="mailrecord_retention_days">';
        esc_html_e('Retention Period (Days)', 'mailrecord');
        echo '</label></th><td>';

        printf(
            '<input type="number" id="mailrecord_retention_days" name="mailrecord_retention_days" value="%s" min="%d" max="%d" class="small-text" required>',
            esc_attr($retention_days),
            self::MIN_RETENTION_DAYS,
            self::MAX_RETENTION_DAYS
        );

        echo '<p class="description">';
        esc_html_e(
            'Eligible submission and email records are removed after this number of days. Default: 90 days.',
            'mailrecord'
        );
        echo '</p></td></tr></table>';

        // Privacy exclusions.
        echo '<h2>' . esc_html__('Privacy Settings', 'mailrecord') . '</h2>';
        echo '<table class="form-table" role="presentation"><tr>';
        echo '<th scope="row"><label for="mailrecord_excluded_fields">';
        esc_html_e('Additional Sensitive Fields', 'mailrecord');
        echo '</label></th><td>';

        printf(
            '<textarea id="mailrecord_excluded_fields" name="mailrecord_excluded_fields" rows="8" class="large-text code" maxlength="%d">%s</textarea>',
            self::MAX_EXCLUSION_INPUT_LENGTH,
            esc_textarea($excluded_fields_text)
        );

        echo '<p class="description">';
        esc_html_e(
            'Enter one field name per line. Matching fields are excluded from stored submissions. Up to 100 field names are accepted.',
            'mailrecord'
        );
        echo '</p><p class="description">';
        esc_html_e(
            'Built-in exclusions for passwords, tokens, and payment security fields are also applied.',
            'mailrecord'
        );
        echo '</p></td></tr></table>';

        // Integration toggles.
        echo '<h2>' . esc_html__('Form Integrations', 'mailrecord') . '</h2>';
        echo '<table class="form-table" role="presentation">';

        foreach ($supported_integrations as $slug => $label) {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td>';

            printf(
                '<label><input type="checkbox" name="mailrecord_enabled_integrations[]" value="%s" %s> %s</label>',
                esc_attr($slug),
                checked(in_array($slug, $enabled_integrations, true), true, false),
                esc_html__('Enable submission capture for this integration', 'mailrecord')
            );

            echo '</td></tr>';
        }

        echo '</table>';

        submit_button(__('Save Settings', 'mailrecord'));
        echo '</form></div>';
    }

    /**
     * Save MailRecord settings securely.
     *
     * @return void
     */
    public static function save()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__(
                    'You do not have permission to change these settings.',
                    'mailrecord'
                )
            );
        }

        check_admin_referer(
            'mailrecord_save_settings',
            'mailrecord_settings_nonce'
        );

        $has_invalid = false;

        // Retention: only accept a plain integer in the configured range.
        if (
            isset($_POST['mailrecord_retention_days']) &&
            is_scalar($_POST['mailrecord_retention_days'])
        ) {
            $raw_retention = trim((string) wp_unslash($_POST['mailrecord_retention_days']));

            if (
                preg_match('/^[0-9]+$/', $raw_retention) &&
                (int) $raw_retention >= self::MIN_RETENTION_DAYS &&
                (int) $raw_retention <= self::MAX_RETENTION_DAYS
            ) {
                update_option('mailrecord_retention_days', (int) $raw_retention, false);
            } else {
                $has_invalid = true;
            }
        } else {
            $has_invalid = true;
        }

        // Privacy exclusion list: bounded input, sanitized entries, deduplicated.
        $excluded_fields = array();

        if (
            isset($_POST['mailrecord_excluded_fields']) &&
            is_string($_POST['mailrecord_excluded_fields'])
        ) {
            $raw_fields = wp_unslash($_POST['mailrecord_excluded_fields']);

            if (strlen($raw_fields) > self::MAX_EXCLUSION_INPUT_LENGTH) {
                $raw_fields = substr($raw_fields, 0, self::MAX_EXCLUSION_INPUT_LENGTH);
                $has_invalid = true;
            }

            $raw_fields = sanitize_textarea_field($raw_fields);
            $field_lines = preg_split('/\r\n|\r|\n/', $raw_fields);

            foreach ($field_lines as $field_name) {
                $field_name = trim(sanitize_text_field($field_name));

                if ('' === $field_name) {
                    continue;
                }

                if (strlen($field_name) > self::MAX_FIELD_NAME_LENGTH) {
                    $field_name = substr($field_name, 0, self::MAX_FIELD_NAME_LENGTH);
                    $has_invalid = true;
                }

                $excluded_fields[] = $field_name;

                if (count($excluded_fields) >= self::MAX_EXCLUDED_FIELDS) {
                    if (count($field_lines) > self::MAX_EXCLUDED_FIELDS) {
                        $has_invalid = true;
                    }
                    break;
                }
            }
        } else {
            $has_invalid = true;
        }

        $excluded_fields = array_values(array_unique($excluded_fields));
        update_option('mailrecord_excluded_fields', $excluded_fields, false);

        // Integrations: only accept the built-in allowlist.
        $allowed_integrations = array_keys(self::get_supported_integrations());
        $requested_integrations = array();

        if (
            isset($_POST['mailrecord_enabled_integrations']) &&
            is_array($_POST['mailrecord_enabled_integrations'])
        ) {
            foreach (
                array_slice(
                    wp_unslash($_POST['mailrecord_enabled_integrations']),
                    0,
                    count($allowed_integrations)
                ) as $integration
            ) {
                if (!is_scalar($integration)) {
                    $has_invalid = true;
                    continue;
                }

                $integration = sanitize_key((string) $integration);

                if (in_array($integration, $allowed_integrations, true)) {
                    $requested_integrations[] = $integration;
                } else {
                    $has_invalid = true;
                }
            }
        }

        $requested_integrations = array_values(array_unique($requested_integrations));

        update_option('mailrecord_enabled_integrations', $requested_integrations, false);

        // Redirect back with an explicit result flag.
        $redirect_args = array(
            'page' => 'mailrecord-settings',
        );

        if ($has_invalid) {
            $redirect_args['mailrecord_settings_error'] = '1';
        } else {
            $redirect_args['mailrecord_updated'] = '1';
        }

        wp_safe_redirect(
            add_query_arg($redirect_args, admin_url('admin.php'))
        );
        exit;
    }
}