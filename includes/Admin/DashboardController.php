<?php
/**
 * MailRecord Dashboard Controller
 *
 * Retrieves dashboard statistics for selected date ranges.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class DashboardController
{
    /** Supported dashboard periods. */
    private const ALLOWED_PERIODS = array('today', '7days', '30days', 'all');

    /**
     * Retrieve dashboard statistics.
     *
     * @param string $period Date range.
     * @return array|\WP_Error Dashboard statistics or error.
     */
    public function get_stats($period = 'all')
    {
        global $wpdb;

        $tables = $this->get_table_names();
        if (is_wp_error($tables)) {
            return $tables;
        }

        if (!$this->table_exists($tables['submissions']) || !$this->table_exists($tables['email_logs'])) {
            return new \WP_Error(
                'mailrecord_dashboard_tables_missing',
                __('MailRecord database tables could not be found. Please check the plugin database installation.', 'mailrecord')
            );
        }

        $period = $this->normalize_period($period);
        $date_from = $this->get_period_start($period);

        $stats = array(
            'period' => $period,
            'total_submissions' => 0,
            'total_emails' => 0,
            'successful_emails' => 0,
            'failed_emails' => 0,
            'pending_emails' => 0,
        );

        if ($date_from) {
            $submission_sql = $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$tables['submissions']}` WHERE submitted_at >= %s",
                $date_from
            );
        } else {
            $submission_sql = "SELECT COUNT(*) FROM `{$tables['submissions']}`";
        }

        $submission_count = $wpdb->get_var($submission_sql);
        if ('' !== (string) $wpdb->last_error || null === $submission_count || !is_numeric($submission_count)) {
            return new \WP_Error(
                'mailrecord_dashboard_submission_query_failed',
                __('Could not retrieve submission statistics.', 'mailrecord')
            );
        }

        $stats['total_submissions'] = max(0, (int) $submission_count);

        $email_select = "SELECT
            COUNT(*) AS total_emails,
            COALESCE(SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END), 0) AS successful_emails,
            COALESCE(SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END), 0) AS failed_emails,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_emails
            FROM `{$tables['email_logs']}`";

        $email_sql = $date_from
            ? $wpdb->prepare($email_select . ' WHERE attempted_at >= %s', $date_from)
            : $email_select;

        $email_stats = $wpdb->get_row($email_sql, ARRAY_A);
        if ('' !== (string) $wpdb->last_error || !is_array($email_stats)) {
            return new \WP_Error(
                'mailrecord_dashboard_email_query_failed',
                __('Could not retrieve email statistics.', 'mailrecord')
            );
        }

        foreach (array('total_emails', 'successful_emails', 'failed_emails', 'pending_emails') as $key) {
            if (!isset($email_stats[$key]) || !is_numeric($email_stats[$key])) {
                return new \WP_Error(
                    'mailrecord_dashboard_email_data_invalid',
                    __('Email statistics returned an invalid result.', 'mailrecord')
                );
            }
            $stats[$key] = max(0, (int) $email_stats[$key]);
        }

        return $stats;
    }

    /**
     * Get daily activity counts for the dashboard chart.
     * All-time totals use the most recent 30 days for the chart.
     *
     * @param string $period Dashboard period.
     * @return array|\WP_Error
     */
    public function get_activity_data($period = 'all')
    {
        global $wpdb;

        $tables = $this->get_table_names();
        if (is_wp_error($tables)) {
            return $tables;
        }

        if (!$this->table_exists($tables['submissions']) || !$this->table_exists($tables['email_logs'])) {
            return new \WP_Error(
                'mailrecord_dashboard_chart_tables_missing',
                __('MailRecord database tables could not be found.', 'mailrecord')
            );
        }

        $period = $this->normalize_period($period);
        $chart_period = 'all' === $period ? '30days' : $period;
        $start = $this->get_period_start($chart_period);

        $days_to_show = 'today' === $chart_period ? 1 : ('7days' === $chart_period ? 7 : 30);
        $timezone = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
        $today = new \DateTimeImmutable('today', $timezone);
        $start_day = $today->modify('-' . ($days_to_show - 1) . ' days');

        $days = array();
        for ($i = 0; $i < $days_to_show; $i++) {
            $day_date = $start_day->modify('+' . $i . ' days');
            $date = $day_date->format('Y-m-d');
            $days[$date] = array(
                'date' => $date,
                'label' => $days_to_show <= 7 ? $day_date->format('D') : $day_date->format('j'),
                'submissions' => 0,
                'emails' => 0,
            );
        }

        $submission_sql = $wpdb->prepare(
            "SELECT DATE(submitted_at) AS activity_date, COUNT(*) AS total FROM `{$tables['submissions']}` WHERE submitted_at >= %s GROUP BY DATE(submitted_at)",
            $start
        );
        $submission_rows = $wpdb->get_results($submission_sql, ARRAY_A);
        if ('' !== (string) $wpdb->last_error || !is_array($submission_rows)) {
            return new \WP_Error(
                'mailrecord_dashboard_chart_submission_failed',
                __('Could not retrieve daily submission activity.', 'mailrecord')
            );
        }

        foreach ($submission_rows as $row) {
            if (!is_array($row) || empty($row['activity_date']) || !isset($row['total']) || !is_numeric($row['total'])) {
                continue;
            }
            $activity_date = (string) $row['activity_date'];
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $activity_date) && isset($days[$activity_date])) {
                $days[$activity_date]['submissions'] = max(0, (int) $row['total']);
            }
        }

        $email_sql = $wpdb->prepare(
            "SELECT DATE(attempted_at) AS activity_date, COUNT(*) AS total FROM `{$tables['email_logs']}` WHERE attempted_at >= %s GROUP BY DATE(attempted_at)",
            $start
        );
        $email_rows = $wpdb->get_results($email_sql, ARRAY_A);
        if ('' !== (string) $wpdb->last_error || !is_array($email_rows)) {
            return new \WP_Error(
                'mailrecord_dashboard_chart_email_failed',
                __('Could not retrieve daily email activity.', 'mailrecord')
            );
        }

        foreach ($email_rows as $row) {
            if (!is_array($row) || empty($row['activity_date']) || !isset($row['total']) || !is_numeric($row['total'])) {
                continue;
            }
            $activity_date = (string) $row['activity_date'];
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $activity_date) && isset($days[$activity_date])) {
                $days[$activity_date]['emails'] = max(0, (int) $row['total']);
            }
        }

        return array(
            'days' => array_values($days),
            'note' => 'all' === $period
                ? __('Showing the most recent 30 days. Statistics cards show all-time totals.', 'mailrecord')
                : '',
        );
    }

    /** Normalize a period against the supported allowlist. */
    private function normalize_period($period)
    {
        if (!is_string($period)) {
            return 'all';
        }
        $period = sanitize_key($period);
        return in_array($period, self::ALLOWED_PERIODS, true) ? $period : 'all';
    }

    /**
     * Get the start date for a period using the WordPress site timezone.
     *
     * @param string $period Period key.
     * @return string|null MySQL datetime or null for all time.
     */
    private function get_period_start($period)
    {
        if ('all' === $period) {
            return null;
        }

        $timezone = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $timezone);

        if ('today' === $period) {
            $start = $now->setTime(0, 0, 0);
        } elseif ('7days' === $period) {
            $start = $now->modify('-6 days')->setTime(0, 0, 0);
        } elseif ('30days' === $period) {
            $start = $now->modify('-29 days')->setTime(0, 0, 0);
        } else {
            return null;
        }

        return $start->format('Y-m-d H:i:s');
    }

    /**
     * Build trusted table names and validate the identifier format.
     *
     * @return array|\WP_Error
     */
    private function get_table_names()
    {
        global $wpdb;

        $submissions = $wpdb->prefix . 'mailrecord_submissions';
        $email_logs = $wpdb->prefix . 'mailrecord_email_logs';

        // Table identifiers cannot be parameterized. Only allow WordPress-style identifiers.
        if (!preg_match('/^[A-Za-z0-9_]+$/', $submissions) || !preg_match('/^[A-Za-z0-9_]+$/', $email_logs)) {
            return new \WP_Error(
                'mailrecord_dashboard_table_name_invalid',
                __('MailRecord database table names are invalid.', 'mailrecord')
            );
        }

        return array('submissions' => $submissions, 'email_logs' => $email_logs);
    }

    /**
     * Check whether a database table exists.
     *
     * @param string $table_name Table name.
     * @return bool
     */
    private function table_exists($table_name)
    {
        global $wpdb;

        if (!is_string($table_name) || !preg_match('/^[A-Za-z0-9_]+$/', $table_name)) {
            return false;
        }

        $escaped_table_name = $wpdb->esc_like($table_name);
        $sql = $wpdb->prepare('SHOW TABLES LIKE %s', $escaped_table_name);
        $existing_table = $wpdb->get_var($sql);

        return $existing_table === $table_name;
    }
}