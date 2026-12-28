<?php
/**
 * MailRecord Integrations Controller
 *
 * Displays availability, settings, registration, and readiness
 * of supported form integrations.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class IntegrationsController
{
    /**
     * Supported built-in integrations.
     *
     * @return array
     */
    private function get_integration_definitions()
    {
        return array(
            'contact-form-7' => array(
                'name' => 'Contact Form 7',
                'class' => '\\MailRecord\\Integrations\\ContactForm7\\Adapter',
            ),
            'metform' => array(
                'name' => 'MetForm',
                'class' => '\\MailRecord\\Integrations\\MetForm\\Adapter',
            ),
        );
    }

    /**
     * Get the enabled built-in integration slugs.
     *
     * @return array
     */
    private function get_enabled_integrations()
    {
        $default_enabled = array('contact-form-7', 'metform');

        $enabled = get_option(
            'mailrecord_enabled_integrations',
            $default_enabled
        );

        if (!is_array($enabled)) {
            $enabled = $default_enabled;
        }

        $allowed = array_keys($this->get_integration_definitions());
        $normalized = array();

        foreach ($enabled as $slug) {
            if (!is_string($slug)) {
                continue;
            }

            $slug = sanitize_key($slug);

            if (in_array($slug, $allowed, true)) {
                $normalized[] = $slug;
            }
        }

        return array_values(array_unique($normalized));
    }


    /**
     * Gather status information for each integration.
     *
     * @return array
     */
    private function get_integrations()
    {
        $definitions = $this->get_integration_definitions();
        $enabled_integrations = $this->get_enabled_integrations();
        $integrations = array();

        foreach ($definitions as $slug => $definition) {
            $available = false;
            $registered = false;
            $adapter_exists = class_exists($definition['class']);
            $enabled = in_array($slug, $enabled_integrations, true);

            if ($adapter_exists) {
                try {
                    $adapter_class = $definition['class'];

                    if (is_string($adapter_class) && class_exists($adapter_class)) {
                        $adapter = new $adapter_class();

                        if ($adapter instanceof \MailRecord\Integrations\IntegrationInterface) {
                            if (is_callable(array($adapter, 'is_available'))) {
                                $available = (bool) $adapter->is_available();
                            }

                            if (
                                class_exists('\\MailRecord\\Integrations\IntegrationManager')
                                && is_callable(array('\\MailRecord\\Integrations\IntegrationManager', 'is_registered'))
                            ) {
                                $registered = (bool) \MailRecord\Integrations\IntegrationManager::is_registered($slug);
                            }
                        }
                    }
                } catch (\Throwable $error) {
                    // Status display should not fail because an integration throws.
                    if (function_exists('do_action')) {
                        try {
                            do_action('mailrecord_integration_error', $slug, $error);
                        } catch (\Throwable $hook_error) {
                            // Ignore errors from diagnostic hooks.
                        }
                    }
                }
            }

            if (!$available) {
                $status = 'unavailable';
                $status_label = __('Plugin not detected', 'mailrecord');
            } elseif (!$enabled) {
                $status = 'disabled';
                $status_label = __('Disabled in MailRecord', 'mailrecord');
            } elseif ($registered) {
                $status = 'ready';
                $status_label = __('Ready', 'mailrecord');
            } else {
                $status = 'not_registered';
                $status_label = __('Not registered', 'mailrecord');
            }

            $integrations[] = array(
                'slug' => $slug,
                'name' => $definition['name'],
                'adapter_exists' => $adapter_exists,
                'available' => $available,
                'enabled' => $enabled,
                'registered' => $registered,
                'status' => $status,
                'status_label' => $status_label,
            );
        }

        return $integrations;
    }

    /**
     * Render a status badge.
     *
     * @param string $status Status key.
     * @param string $label Status text.
     * @return void
     */
    private function render_badge($status, $label)
    {
        $classes = array(
            'ready' => 'mailrecord-status-ready',
            'disabled' => 'mailrecord-status-disabled',
            'unavailable' => 'mailrecord-status-unavailable',
            'not_registered' => 'mailrecord-status-warning',
        );

        $class = isset($classes[$status])
            ? $classes[$status]
            : 'mailrecord-status-unavailable';

        printf(
            '<span class="mailrecord-integration-badge %s">%s</span>',
            esc_attr($class),
            esc_html($label)
        );
    }

    /**
     * Render the Integrations administration page.
     *
     * @return void
     */
    public function render()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mailrecord'));
        }

        $integrations = $this->get_integrations();

        echo '<div class="wrap mailrecord-integrations">';
        echo '<h1>' . esc_html__('MailRecord Integrations', 'mailrecord') . '</h1>';
        echo '<p>' . esc_html__('Check supported form plugins and whether MailRecord is ready to capture their submissions.', 'mailrecord') . '</p>';

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th scope="col">' . esc_html__('Integration', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Plugin Availability', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('MailRecord Setting', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Hook Registration', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Overall Status', 'mailrecord') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($integrations as $integration) {
            if (!is_array($integration)) {
                continue;
            }

            echo '<tr>';
            printf('<td><strong>%s</strong></td>', esc_html($integration['name']));

            echo '<td>';
            $this->render_badge(
                $integration['available'] ? 'ready' : 'unavailable',
                $integration['available'] ? __('Detected', 'mailrecord') : __('Not detected', 'mailrecord')
            );
            echo '</td>';

            echo '<td>';
            $this->render_badge(
                $integration['enabled'] ? 'ready' : 'disabled',
                $integration['enabled'] ? __('Enabled', 'mailrecord') : __('Disabled', 'mailrecord')
            );
            echo '</td>';

            echo '<td>';
            if ($integration['registered']) {
                $this->render_badge('ready', __('Registered', 'mailrecord'));
            } elseif (!$integration['available']) {
                $this->render_badge('unavailable', __('Waiting for plugin', 'mailrecord'));
            } elseif (!$integration['enabled']) {
                $this->render_badge('disabled', __('Not registered (disabled)', 'mailrecord'));
            } else {
                $this->render_badge('not_registered', __('Not registered', 'mailrecord'));
            }
            echo '</td>';

            echo '<td>';
            $this->render_badge($integration['status'], $integration['status_label']);
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';

        echo '<div class="notice notice-info inline" style="margin-top:20px;">';
        echo '<p>';
        esc_html_e('Ready means the form plugin is detected, its integration is enabled in MailRecord settings, and MailRecord registered its hooks. This status does not guarantee that every form submission will be captured; test a form after setup.', 'mailrecord');
        echo '</p>';
        echo '</div>';

        echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=mailrecord-settings')) . '">';
        esc_html_e('Manage Integration Settings', 'mailrecord');
        echo '</a></p>';

        echo '</div>';
    }
}