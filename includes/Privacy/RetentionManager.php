<?php
/**
 * MailRecord Retention Manager
 *
 * Automatically removes old submission and email records in bounded batches.
 *
 * @package MailRecord
 */

namespace MailRecord\Privacy;

if (!defined('ABSPATH')) {
    exit;
}

class RetentionManager
{
    /**
     * WordPress scheduled event hook.
     *
     * @var string
     */
    const CRON_HOOK = 'mailrecord_daily_retention_cleanup';

    /**
     * Continuation event hook for large cleanup jobs.
     *
     * @var string
     */
    const CONTINUE_HOOK = 'mailrecord_retention_cleanup_continue';

    /**
     * Default retention period in days.
     *
     * @var int
     */
    const DEFAULT_RETENTION_DAYS = 90;

    /**
     * Maximum allowed retention period.
     *
     * @var int
     */
    const MAX_RETENTION_DAYS = 3650;

    /**
     * Rows processed per SQL statement.
     *
     * @var int
     */
    const BATCH_SIZE = 500;

    /**
     * Maximum batches of each operation per run.
     *
     * @var int
     */
    const MAX_BATCHES_PER_RUN = 10;

    /**
     * Register the daily cleanup event.
     *
     * @return void
     */
    public static function register()
    {
        add_action(self::CRON_HOOK, array(__CLASS__, 'cleanup'));
        add_action(self::CONTINUE_HOOK, array(__CLASS__, 'cleanup'));

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(
                time() + HOUR_IN_SECONDS,
                'daily',
                self::CRON_HOOK
            );
        }
    }

    /**
     * Remove scheduled cleanup events.
     *
     * @return void
     */
    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
        wp_clear_scheduled_hook(self::CONTINUE_HOOK);
    }

    /**
     * Clean up expired records in bounded batches.
     *
     * Email logs associated with expired submissions are unlinked first.
     * This preserves newer email logs when their related submission expires.
     *
     * @return array|\WP_Error Cleanup results or an error.
     */
    public static function cleanup()
    {
        global $wpdb;

        if (!isset($wpdb) || !is_object($wpdb) || !isset($wpdb->prefix)) {
            return new \WP_Error(
                'mailrecord_retention_database_unavailable',
                __('MailRecord could not access the database for retention cleanup.', 'mailrecord')
            );
        }

        $retention_days = self::get_retention_days();

        try {
            $cutoff_date = current_datetime()
                ->modify('-' . $retention_days . ' days')
                ->format('Y-m-d H:i:s');
        } catch (\Throwable $error) {
            return new \WP_Error(
                'mailrecord_retention_cutoff_failed',
                __('MailRecord could not calculate the retention cutoff date.', 'mailrecord')
            );
        }

        $submissions_table = $wpdb->prefix . 'mailrecord_submissions';
        $email_logs_table = $wpdb->prefix . 'mailrecord_email_logs';

        if (
            !self::is_valid_table_name($submissions_table)
            || !self::is_valid_table_name($email_logs_table)
        ) {
            return new \WP_Error(
                'mailrecord_retention_invalid_table',
                __('MailRecord could not safely access its retention tables.', 'mailrecord')
            );
        }

        $unlinked_records = 0;
        $deleted_email_logs = 0;
        $deleted_submissions = 0;
        $batch_count = 0;
        $has_more = false;

        /*
         * Unlink older submissions from email logs in limited batches.
         * Each batch changes matching rows, so the next statement
         * progresses to remaining rows.
         */
        for ($batch = 0; $batch < self::MAX_BATCHES_PER_RUN; $batch++) {
            $unlink_sql = $wpdb->prepare(
                "UPDATE {$email_logs_table}
                SET submission_id = NULL
                WHERE submission_id IN (
                    SELECT id
                    FROM {$submissions_table}
                    WHERE submitted_at < %s
                )
                LIMIT %d",
                $cutoff_date,
                self::BATCH_SIZE
            );

            $wpdb->last_error = '';
            $affected = $wpdb->query($unlink_sql);

            if (false === $affected || !empty($wpdb->last_error)) {
                return new \WP_Error(
                    'mailrecord_retention_unlink_failed',
                    __('Could not disconnect expired submission records from email logs.', 'mailrecord')
                );
            }

            $unlinked_records += (int) $affected;
            $batch_count++;

            if ((int) $affected < self::BATCH_SIZE) {
                break;
            }

            if ($batch === self::MAX_BATCHES_PER_RUN - 1) {
                $has_more = true;
            }
        }

        /*
         * Delete expired email logs in limited batches.
         */
        for ($batch = 0; $batch < self::MAX_BATCHES_PER_RUN; $batch++) {
            $delete_email_sql = $wpdb->prepare(
                "DELETE FROM {$email_logs_table}
                WHERE attempted_at < %s
                LIMIT %d",
                $cutoff_date,
                self::BATCH_SIZE
            );

            $wpdb->last_error = '';
            $affected = $wpdb->query($delete_email_sql);

            if (false === $affected || !empty($wpdb->last_error)) {
                return new \WP_Error(
                    'mailrecord_retention_email_delete_failed',
                    __('Could not delete expired email records.', 'mailrecord')
                );
            }

            $deleted_email_logs += (int) $affected;
            $batch_count++;

            if ((int) $affected < self::BATCH_SIZE) {
                break;
            }

            if ($batch === self::MAX_BATCHES_PER_RUN - 1) {
                $has_more = true;
            }
        }

        /*
         * Delete expired submissions only when no email log still points
         * to them. This protects referential integrity if unlinking was
         * interrupted or a row could not be processed.
         */
        for ($batch = 0; $batch < self::MAX_BATCHES_PER_RUN; $batch++) {
            $delete_submission_sql = $wpdb->prepare(
                "DELETE submissions
                FROM {$submissions_table} AS submissions
                LEFT JOIN {$email_logs_table} AS email_logs
                    ON email_logs.submission_id = submissions.id
                WHERE submissions.submitted_at < %s
                    AND email_logs.id IS NULL
                LIMIT %d",
                $cutoff_date,
                self::BATCH_SIZE
            );

            $wpdb->last_error = '';
            $affected = $wpdb->query($delete_submission_sql);

            if (false === $affected || !empty($wpdb->last_error)) {
                return new \WP_Error(
                    'mailrecord_retention_submission_delete_failed',
                    __('Could not delete expired submission records.', 'mailrecord')
                );
            }

            $deleted_submissions += (int) $affected;
            $batch_count++;

            if ((int) $affected < self::BATCH_SIZE) {
                break;
            }

            if ($batch === self::MAX_BATCHES_PER_RUN - 1) {
                $has_more = true;
            }
        }

        /*
         * Schedule a continuation if any operation reached its batch cap.
         * This avoids one oversized cron request and lets large databases
         * be cleaned up gradually.
         */
        if ($has_more && !wp_next_scheduled(self::CONTINUE_HOOK)) {
            wp_schedule_single_event(
                time() + 5 * MINUTE_IN_SECONDS,
                self::CONTINUE_HOOK
            );
        }

        $results = array(
            'retention_days' => $retention_days,
            'unlinked_email_logs' => $unlinked_records,
            'deleted_email_logs' => $deleted_email_logs,
            'deleted_submissions' => $deleted_submissions,
            'cutoff_date' => $cutoff_date,
            'batches_processed' => $batch_count,
            'continuation_scheduled' => $has_more,
        );

        do_action('mailrecord_retention_cleanup_completed', $results);

        return $results;
    }

    /**
     * Validate a database table identifier.
     *
     * @param string $table_name Table name.
     * @return bool
     */
    private static function is_valid_table_name($table_name)
    {
        return is_string($table_name)
            && (bool) preg_match('/^[A-Za-z0-9_]+$/', $table_name);
    }

    /**
     * Get the configured retention period.
     *
     * @return int
     */
    private static function get_retention_days()
    {
        $retention_days = get_option(
            'mailrecord_retention_days',
            self::DEFAULT_RETENTION_DAYS
        );

        if (!is_numeric($retention_days)) {
            return self::DEFAULT_RETENTION_DAYS;
        }

        $retention_days = absint($retention_days);

        if (0 === $retention_days) {
            return self::DEFAULT_RETENTION_DAYS;
        }

        return min(
            $retention_days,
            self::MAX_RETENTION_DAYS
        );
    }
}