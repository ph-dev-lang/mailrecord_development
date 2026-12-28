<?php
/**
 * MailRecord Admin Notice Controller
 *
 * Displays feedback messages after administrative actions.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class AdminNoticeController
{
    /**
     * Register notice display hook.
     *
     * @return void
     */
    public static function register()
    {
        add_action('admin_notices', array(__CLASS__, 'display_notice'));
    }

    /**
     * Display a MailRecord notice using an allowlisted notice code.
     *
     * @return void
     */
    public static function display_notice()
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        if (!isset($_GET['mailrecord_notice']) || !is_string($_GET['mailrecord_notice'])) {
            return;
        }

        $raw_notice_code = wp_unslash($_GET['mailrecord_notice']);

        // Reject unexpectedly long or malformed values before sanitizing.
        if (strlen($raw_notice_code) > 64 || !preg_match('/^[a-zA-Z0-9_-]+$/', $raw_notice_code)) {
            return;
        }

        $notice_code = sanitize_key($raw_notice_code);

        $messages = array(
            'submission_deleted' => __('Submission deleted successfully.', 'mailrecord'),
            'email_deleted' => __('Email log deleted successfully.', 'mailrecord'),
            'bulk_submissions_deleted' => __('Selected submissions deleted successfully. Associated email logs were preserved.', 'mailrecord'),
            'bulk_emails_deleted' => __('Selected email logs deleted successfully.', 'mailrecord'),
            'bulk_failed_emails_deleted' => __('Selected failed email logs deleted successfully.', 'mailrecord'),
            'bulk_delete_partial' => __('Some submissions were deleted, but some could not be deleted.', 'mailrecord'),
            'delete_failed' => __('The record could not be deleted. Please try again.', 'mailrecord'),
            'bulk_delete_failed' => __('The selected records could not be deleted. Please try again.', 'mailrecord'),
            'invalid_id' => __('The requested record ID is invalid.', 'mailrecord'),
            'not_found' => __('The requested record was not found.', 'mailrecord'),
            'no_records_selected' => __('Please select at least one record.', 'mailrecord'),
            'no_failed_records_selected' => __('No selected records were eligible for deletion. Only failed email records can be deleted from this page.', 'mailrecord'),
            'invalid_bulk_action' => __('Please select a valid bulk action.', 'mailrecord'),
            'export_failed' => __('The CSV export could not be completed.', 'mailrecord'),
            'settings_saved' => __('MailRecord settings saved successfully.', 'mailrecord'),
        );

        if (!isset($messages[$notice_code])) {
            return;
        }

        $error_codes = array(
            'delete_failed',
            'bulk_delete_failed',
            'bulk_delete_partial',
            'invalid_id',
            'not_found',
            'no_records_selected',
            'no_failed_records_selected',
            'invalid_bulk_action',
            'export_failed',
        );

        $notice_type = in_array($notice_code, $error_codes, true) ? 'error' : 'success';
        $role = 'error' === $notice_type ? 'alert' : 'status';

        printf(
            '<div class="notice notice-%1$s is-dismissible" role="%2$s"><p>%3$s</p></div>',
            esc_attr($notice_type),
            esc_attr($role),
            esc_html($messages[$notice_code])
        );
    }
}