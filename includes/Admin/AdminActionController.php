<?php
/**
 * MailRecord Admin Action Controller
 *
 * Handles secure administrative record deletion.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class AdminActionController
{
    /**
     * Register admin action handlers.
     *
     * @return void
     */
    public static function register()
    {
        add_action(
            'admin_post_mailrecord_delete_submission',
            array(__CLASS__, 'delete_submission')
        );

        add_action(
            'admin_post_mailrecord_delete_email',
            array(__CLASS__, 'delete_email')
        );

        add_action(
            'admin_post_mailrecord_bulk_delete_submissions',
            array(__CLASS__, 'bulk_delete_submissions')
        );

        add_action(
            'admin_post_mailrecord_bulk_delete_emails',
            array(__CLASS__, 'bulk_delete_emails')
        );

        add_action(
            'admin_post_mailrecord_bulk_delete_failed_emails',
            array(__CLASS__, 'bulk_delete_failed_emails')
        );
    }

    /**
     * Delete one submission.
     *
     * @return void
     */
    public static function delete_submission()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to delete records.', 'mailrecord'),
                '',
                array('response' => 403)
            );
        }

        $submission_id = isset($_POST['submission_id'])
            ? absint($_POST['submission_id'])
            : 0;

        if (0 === $submission_id) {
            self::redirect('mailrecord-submissions', 'invalid_id');
        }

        check_admin_referer(
            'mailrecord_delete_submission_' . $submission_id
        );

        try {
            $deleter = new \MailRecord\Submissions\SubmissionDeleter();
            $result = $deleter->delete($submission_id);
        } catch (\Throwable $error) {
            self::redirect('mailrecord-submissions', 'delete_failed');
        }

        if (is_wp_error($result)) {
            self::redirect('mailrecord-submissions', 'delete_failed');
        }

        if (false === $result) {
            self::redirect('mailrecord-submissions', 'not_found');
        }

        self::redirect('mailrecord-submissions', 'submission_deleted');
    }

    /**
     * Delete one email log.
     *
     * @return void
     */
    public static function delete_email()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to delete records.', 'mailrecord'),
                '',
                array('response' => 403)
            );
        }

        $email_log_id = isset($_POST['email_log_id'])
            ? absint($_POST['email_log_id'])
            : 0;

        if (0 === $email_log_id) {
            self::redirect('mailrecord-email-logs', 'invalid_id');
        }

        check_admin_referer(
            'mailrecord_delete_email_' . $email_log_id
        );

        try {
            $deleter = new \MailRecord\Email\EmailDeleter();
            $result = $deleter->delete($email_log_id);
        } catch (\Throwable $error) {
            self::redirect('mailrecord-email-logs', 'delete_failed');
        }

        if (is_wp_error($result)) {
            self::redirect('mailrecord-email-logs', 'delete_failed');
        }

        if (false === $result) {
            self::redirect('mailrecord-email-logs', 'not_found');
        }

        self::redirect('mailrecord-email-logs', 'email_deleted');
    }

    /**
     * Bulk delete selected submissions while preserving linked email logs.
     *
     * @return void
     */
    public static function bulk_delete_submissions()
    {
        self::check_permissions('mailrecord_bulk_delete_submissions');

        $bulk_action = isset($_POST['bulk_action'])
            ? sanitize_key(wp_unslash($_POST['bulk_action']))
            : '';

        if ('delete' !== $bulk_action) {
            self::redirect('mailrecord-submissions', 'invalid_bulk_action');
        }

        $submission_ids = self::get_selected_ids('submission_ids');

        if (empty($submission_ids)) {
            self::redirect('mailrecord-submissions', 'no_records_selected');
        }

        $deleted = 0;
        $failed = 0;

        try {
            $deleter = new \MailRecord\Submissions\SubmissionDeleter();

            foreach ($submission_ids as $submission_id) {
                // false means linked email logs are intentionally retained.
                $result = $deleter->delete($submission_id, false);

                if (is_wp_error($result) || false === $result) {
                    $failed++;
                } else {
                    $deleted++;
                }
            }
        } catch (\Throwable $error) {
            $failed = count($submission_ids) - $deleted;
        }

        if (0 === $deleted) {
            self::redirect('mailrecord-submissions', 'bulk_delete_failed');
        }

        self::redirect(
            'mailrecord-submissions',
            0 < $failed ? 'bulk_delete_partial' : 'bulk_submissions_deleted'
        );
    }

    /**
     * Bulk delete selected email logs.
     *
     * @return void
     */
    public static function bulk_delete_emails()
    {
        self::check_permissions('mailrecord_bulk_delete_emails');

        $bulk_action = isset($_POST['bulk_action'])
            ? sanitize_key(wp_unslash($_POST['bulk_action']))
            : '';

        if ('delete' !== $bulk_action) {
            self::redirect('mailrecord-email-logs', 'invalid_bulk_action');
        }

        $email_log_ids = self::get_selected_ids('email_log_ids');

        if (empty($email_log_ids)) {
            self::redirect('mailrecord-email-logs', 'no_records_selected');
        }

        try {
            $deleter = new \MailRecord\Email\EmailDeleter();
            $result = $deleter->delete_many($email_log_ids);
        } catch (\Throwable $error) {
            self::redirect('mailrecord-email-logs', 'bulk_delete_failed');
        }

        if (is_wp_error($result) || false === $result) {
            self::redirect('mailrecord-email-logs', 'bulk_delete_failed');
        }

        self::redirect('mailrecord-email-logs', 'bulk_emails_deleted');
    }

    /**
     * Bulk delete selected failed email logs only.
     *
     * The submitted IDs are re-checked against the database so that
     * non-failed records cannot be deleted through this endpoint.
     *
     * @return void
     */
    public static function bulk_delete_failed_emails()
    {
        self::check_permissions('mailrecord_bulk_delete_failed_emails');

        $bulk_action = isset($_POST['bulk_action'])
            ? sanitize_key(wp_unslash($_POST['bulk_action']))
            : '';

        if ('delete' !== $bulk_action) {
            self::redirect('mailrecord-failed-emails', 'invalid_bulk_action');
        }

        $email_log_ids = self::get_selected_ids('email_log_ids');

        if (empty($email_log_ids)) {
            self::redirect('mailrecord-failed-emails', 'no_records_selected');
        }

        $failed_ids = array();

        try {
            $email_query = new \MailRecord\Email\EmailQuery();

            foreach ($email_log_ids as $email_log_id) {
                $email = $email_query->get_by_id($email_log_id);

                if (
                    is_array($email) &&
                    isset($email['status']) &&
                    'failed' === $email['status']
                ) {
                    $failed_ids[] = $email_log_id;
                }
            }
        } catch (\Throwable $error) {
            self::redirect('mailrecord-failed-emails', 'bulk_delete_failed');
        }

        if (empty($failed_ids)) {
            self::redirect(
                'mailrecord-failed-emails',
                'no_failed_records_selected'
            );
        }

        try {
            $deleter = new \MailRecord\Email\EmailDeleter();
            $result = $deleter->delete_many($failed_ids);
        } catch (\Throwable $error) {
            self::redirect('mailrecord-failed-emails', 'bulk_delete_failed');
        }

        if (is_wp_error($result) || false === $result) {
            self::redirect('mailrecord-failed-emails', 'bulk_delete_failed');
        }

        self::redirect(
            'mailrecord-failed-emails',
            'bulk_failed_emails_deleted'
        );
    }

    /**
     * Check capability and nonce for a bulk action.
     *
     * @param string $nonce_action Nonce action name.
     * @return void
     */
    private static function check_permissions($nonce_action)
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to delete records.', 'mailrecord'),
                '',
                array('response' => 403)
            );
        }

        check_admin_referer($nonce_action);
    }

    /**
     * Get and validate selected record IDs from the request.
     *
     * @param string $field POST field name.
     * @return array
     */
    private static function get_selected_ids($field)
    {
        if (
            !isset($_POST[$field]) ||
            !is_array($_POST[$field])
        ) {
            return array();
        }

        $raw_ids = wp_unslash($_POST[$field]);

        if (!is_array($raw_ids)) {
            return array();
        }

        // Reject malformed arrays rather than coercing nested values to IDs.
        $ids = array();

        foreach ($raw_ids as $raw_id) {
            if (!is_scalar($raw_id)) {
                continue;
            }

            $raw_id = (string) $raw_id;

            // Accept only plain positive decimal integers.
            if ('' === $raw_id || !ctype_digit($raw_id)) {
                continue;
            }

            $id = absint($raw_id);

            if (0 < $id) {
                $ids[] = $id;
            }
        }

        $ids = array_values(array_unique($ids));

        // Bound bulk requests to avoid excessively large delete queries.
        // Reject the entire request instead of silently deleting only a subset.
        if (500 < count($ids)) {
            return array();
        }

        return $ids;
    }

    /**
     * Safely redirect to a MailRecord admin page.
     *
     * @param string $page   Admin page slug.
     * @param string $notice Notice code.
     * @return void
     */
    private static function redirect($page, $notice)
    {
        $allowed_pages = array(
            'mailrecord-submissions',
            'mailrecord-email-logs',
            'mailrecord-failed-emails',
        );

        if (!in_array($page, $allowed_pages, true)) {
            $page = 'mailrecord-submissions';
        }

        $url = add_query_arg(
            array(
                'page' => $page,
                'mailrecord_notice' => sanitize_key($notice),
            ),
            admin_url('admin.php')
        );

        wp_safe_redirect($url);
        exit;
    }
}