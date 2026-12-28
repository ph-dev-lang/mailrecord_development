<?php
/**
 * MailRecord Database Upgrader
 *
 * Checks whether the database needs an update.
 *
 * @package MailRecord
 */

namespace MailRecord\Database;

if (!defined('ABSPATH')) {
    exit;
}

class Upgrader
{
    /**
     * Check whether the database needs an update.
     *
     * @return void
     */
    public static function maybe_upgrade()
    {
        // Confirm the required WordPress option functions are available.
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return;
        }

        // Make sure the installer class and its version constant are available.
        if (!class_exists(__NAMESPACE__ . '\\Installer')) {
            return;
        }

        $current_version = Installer::DB_VERSION;

        if (!is_string($current_version) || $current_version === '') {
            return;
        }

        // Read the installed version; malformed option values are treated as old.
        $installed_version = get_option('mailrecord_db_version', '0.0.0');

        if (!is_string($installed_version) || $installed_version === '') {
            $installed_version = '0.0.0';
        }

        // Stop if the database is already up to date.
        if (version_compare($installed_version, $current_version, '>=')) {
            return;
        }

        // Attempt to install/update tables. Do not expose exception details.
        try {
            Installer::install();
        } catch (\Throwable $exception) {
            if (defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) {
                error_log('MailRecord: Database upgrade failed.');
            }
        }
    }
}