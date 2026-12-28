<?php
/**
 * MailRecord Database Installer
 *
 * Creates and updates MailRecord database tables.
 *
 * @package MailRecord
 */

namespace MailRecord\Database;

if (!defined('ABSPATH')) {
    exit;
}

class Installer
{
    /**
     * Current database version.
     *
     * @var string
     */
    const DB_VERSION = '1.0.1';

    /**
     * Install MailRecord database tables.
     *
     * @return void
     */
    public static function install()
    {
        global $wpdb;

        // Verify the WordPress database object is available.
        if (!isset($wpdb) || !is_object($wpdb) || !isset($wpdb->prefix)) {
            return;
        }

        // WordPress table prefixes should contain only letters, numbers and underscores.
        $prefix = (string) $wpdb->prefix;
        if ($prefix === '' || !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            return;
        }

        // Load WordPress database upgrade functions.
        if (!defined('ABSPATH')) {
            return;
        }
        $upgrade_file = ABSPATH . 'wp-admin/includes/upgrade.php';
        if (!is_file($upgrade_file)) {
            return;
        }
        require_once $upgrade_file;

        if (!function_exists('dbDelta') || !method_exists($wpdb, 'get_charset_collate')) {
            return;
        }

        // Get the database character set and collation.
        $charset_collate = $wpdb->get_charset_collate();

        // Build database table names from the validated WordPress prefix.
        $submissions_table = $prefix . 'mailrecord_submissions';
        $email_logs_table = $prefix . 'mailrecord_email_logs';
        $integrations_table = $prefix . 'mailrecord_integrations';

        /* Table 1: Form submissions. */
        $sql_submissions = "CREATE TABLE $submissions_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source_plugin varchar(100) NOT NULL,
            form_id varchar(191) NOT NULL,
            form_name varchar(255) DEFAULT '',
            source_entry_id varchar(191) DEFAULT NULL,
            source_entry_hash char(64) DEFAULT NULL,
            page_url text DEFAULT NULL,
            submitted_data longtext NOT NULL,
            submission_status varchar(30) NOT NULL DEFAULT 'received',
            submitted_at datetime NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_entry_hash (source_entry_hash),
            KEY source_plugin (source_plugin),
            KEY form_id (form_id),
            KEY source_entry_id (source_entry_id),
            KEY submitted_at (submitted_at)
        ) $charset_collate;";

        /* Table 2: Outgoing email activity. */
        $sql_email_logs = "CREATE TABLE $email_logs_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            submission_id bigint(20) unsigned DEFAULT NULL,
            source_plugin varchar(100) DEFAULT '',
            form_id varchar(191) DEFAULT '',
            sender varchar(191) DEFAULT '',
            recipients longtext NOT NULL,
            cc_bcc longtext DEFAULT NULL,
            subject text DEFAULT NULL,
            status varchar(30) NOT NULL DEFAULT 'pending',
            error_message text DEFAULT NULL,
            mailer_source varchar(100) DEFAULT '',
            attempted_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY submission_id (submission_id),
            KEY status (status),
            KEY attempted_at (attempted_at)
        ) $charset_collate;";

        /* Table 3: Supported integrations. */
        $sql_integrations = "CREATE TABLE $integrations_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            plugin_slug varchar(191) NOT NULL,
            plugin_name varchar(255) NOT NULL,
            integration_version varchar(50) DEFAULT '',
            status varchar(30) NOT NULL DEFAULT 'inactive',
            last_detected_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY plugin_slug (plugin_slug),
            KEY status (status)
        ) $charset_collate;";

        // Create or update the tables using WordPress's schema helper.
        dbDelta($sql_submissions);
        dbDelta($sql_email_logs);
        dbDelta($sql_integrations);

        // Save the database version only after dbDelta has run.
        if (function_exists('update_option')) {
            update_option('mailrecord_db_version', self::DB_VERSION);
        }
    }
}