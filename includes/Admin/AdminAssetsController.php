<?php
/**
 * MailRecord Admin Assets Controller
 *
 * Loads MailRecord admin styles only on MailRecord pages.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class AdminAssetsController
{
    /**
     * Register admin asset hooks.
     *
     * @return void
     */
    public static function register()
    {
        add_action(
            'admin_enqueue_scripts',
            array(__CLASS__, 'enqueue_styles'),
            10,
            1
        );
    }

    /**
     * Load MailRecord styles on MailRecord pages only.
     *
     * @param string $hook_suffix Current admin page hook.
     * @return void
     */
    public static function enqueue_styles($hook_suffix)
    {
        if (!is_string($hook_suffix) || $hook_suffix === '') {
            return;
        }

        $allowed_pages = array(
            'toplevel_page_mailrecord',
            'mailrecord_page_mailrecord-submissions',
            'mailrecord_page_mailrecord-email-logs',
            'mailrecord_page_mailrecord-failed-emails',
            'mailrecord_page_mailrecord-integrations',
            'mailrecord_page_mailrecord-settings',
            'admin_page_mailrecord-submission-detail',
        );

        if (!in_array($hook_suffix, $allowed_pages, true)) {
            return;
        }

        // Do not enqueue assets if plugin bootstrap constants are unavailable.
        if (!defined('MAILRECORD_URL') || !defined('MAILRECORD_VERSION')) {
            return;
        }

        $plugin_url = MAILRECORD_URL;
        $version = MAILRECORD_VERSION;

        if (!is_string($plugin_url) || $plugin_url === '' || !is_string($version) || $version === '') {
            return;
        }

        wp_enqueue_style(
            'mailrecord-admin',
            $plugin_url . 'admin/css/admin.css',
            array(),
            $version
        );
    }
}