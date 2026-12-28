<?php
/**
 * MailRecord Email Query
 *
 * Retrieves, searches and filters outgoing email records.
 *
 * @package MailRecord
 */

namespace MailRecord\Email;

if (!defined('ABSPATH')) {
    exit;
}

class EmailQuery
{

    /**
     * Retrieve one email record by its database ID.
     *
     * @param int $email_log_id Email log database ID.
     * @return array|null Email record or null if not found.
     */
    public function get_by_id($email_log_id)
    {

        global $wpdb;

        if (!is_scalar($email_log_id)) {
            return null;
        }

        $email_log_id = absint($email_log_id);

        if (0 === $email_log_id) {
            return null;
        }

        $table_name = $wpdb->prefix . 'mailrecord_email_logs';

        $sql = $wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE id = %d",
            $email_log_id
        );

        return $wpdb->get_row($sql, ARRAY_A);
    }

    /**
     * Retrieve multiple email records.
     *
     * Supported filters:
     * - status
     * - source_plugin
     * - form_id
     * - submission_id
     * - sender
     * - recipient
     * - mailer_source
     * - search
     * - date_from
     * - date_to
     * - per_page
     * - page
     * - orderby
     * - order
     *
     * @param array $args Query arguments.
     * @return array
     */
    public function get_many($args = array())
    {

        global $wpdb;

        $defaults = array(
            'status' => '',
            'source_plugin' => '',
            'form_id' => '',
            'submission_id' => 0,
            'sender' => '',
            'recipient' => '',
            'mailer_source' => '',
            'search' => '',
            'date_from' => '',
            'date_to' => '',
            'per_page' => 20,
            'page' => 1,
            'orderby' => 'attempted_at',
            'order' => 'DESC',
        );

        if (!is_array($args)) {
            $args = array();
        }

        $args = wp_parse_args($args, $defaults);

        // Build safe database conditions.
        $where = $this->build_where($args);

        // Allow only approved sorting columns.
        $allowed_orderby = array(
            'id',
            'attempted_at',
            'completed_at',
            'created_at',
            'status',
            'subject',
        );

        $orderby = sanitize_key($args['orderby']);

        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'attempted_at';
        }

        // Allow only ascending or descending order.
        $order = strtoupper((string) $args['order']);

        if (!in_array($order, array('ASC', 'DESC'), true)) {
            $order = 'DESC';
        }

        // Limit the number of records per request.
        $per_page = absint($args['per_page']);

        if (0 === $per_page) {
            $per_page = 20;
        }

        $per_page = min(100, $per_page);

        // Calculate the pagination offset.
        $page = absint($args['page']);

        if (0 === $page) {
            $page = 1;
        }

        $page = min(100000, $page);

        $offset = ($page - 1) * $per_page;

        // Get the email logs table name.
        $table_name = $wpdb->prefix . 'mailrecord_email_logs';

        // Build the database query.
        $sql = "SELECT *
                FROM {$table_name}
                WHERE {$where['sql']}
                ORDER BY {$orderby} {$order}, id {$order}
                LIMIT %d OFFSET %d";

        // Prepare all SQL values.
        $prepare_values = array_merge(
            $where['values'],
            array(
                $per_page,
                $offset,
            )
        );

        $prepared_sql = $wpdb->prepare(
            $sql,
            $prepare_values
        );

        // Retrieve matching email records.
        $results = $wpdb->get_results(
            $prepared_sql,
            ARRAY_A
        );

        if (!is_array($results)) {
            return array();
        }

        return $results;
    }

    /**
     * Count email records matching the supplied filters.
     *
     * @param array $args Query filters.
     * @return int
     */
    public function count($args = array())
    {

        global $wpdb;

        $where = $this->build_where($args);

        $table_name = $wpdb->prefix . 'mailrecord_email_logs';

        $sql = "SELECT COUNT(*)
                FROM {$table_name}
                WHERE {$where['sql']}";

        if (!empty($where['values'])) {

            $sql = $wpdb->prepare(
                $sql,
                $where['values']
            );
        }

        return (int) $wpdb->get_var($sql);
    }

    /**
     * Build safe SQL conditions.
     *
     * @param array $args Query arguments.
     * @return array
     */
    private function build_where($args)
    {

        global $wpdb;

        $conditions = array('1=1');
        $values = array();

        // Filter by email status.
        $allowed_statuses = array(
            'pending',
            'succeeded',
            'failed',
        );

        if (
            isset($args['status']) &&
            is_scalar($args['status'])
        ) {

            $status = sanitize_key(
                substr((string) $args['status'], 0, 50)
            );

            if (in_array($status, $allowed_statuses, true)) {

                $conditions[] = 'status = %s';
                $values[] = $status;
            }
        }

        // Filter by source plugin.
        if (
            isset($args['source_plugin']) &&
            is_scalar($args['source_plugin']) &&
            '' !== (string) $args['source_plugin']
        ) {

            $conditions[] = 'source_plugin = %s';

            $values[] = sanitize_key(
                substr((string) $args['source_plugin'], 0, 100)
            );
        }

        // Filter by form ID.
        if (
            isset($args['form_id']) &&
            is_scalar($args['form_id']) &&
            '' !== (string) $args['form_id']
        ) {

            $conditions[] = 'form_id = %s';

            $values[] = sanitize_text_field(
                substr((string) $args['form_id'], 0, 191)
            );
        }

        // Filter by related submission ID.
        if (
            isset($args['submission_id']) &&
            is_scalar($args['submission_id']) &&
            '' !== (string) $args['submission_id']
        ) {

            $submission_id = absint(
                $args['submission_id']
            );

            if ($submission_id > 0) {

                $conditions[] = 'submission_id = %d';
                $values[] = $submission_id;
            }
        }

        // Filter by sender address.
        if (
            isset($args['sender']) &&
            is_scalar($args['sender']) &&
            '' !== (string) $args['sender']
        ) {

            $sender = sanitize_email(
                substr((string) $args['sender'], 0, 320)
            );

            if (is_email($sender)) {

                $conditions[] = 'sender = %s';
                $values[] = $sender;
            }
        }

        // Filter by recipient address.
        if (
            isset($args['recipient']) &&
            is_scalar($args['recipient'])
        ) {

            $recipient = sanitize_text_field(
                substr((string) $args['recipient'], 0, 320)
            );

            if ('' !== $recipient) {

                $like = '%' . $wpdb->esc_like($recipient) . '%';

                $conditions[] = '(
                    recipients LIKE %s
                    OR cc_bcc LIKE %s
                )';

                $values[] = $like;
                $values[] = $like;
            }
        }

        // Filter by mailer source.
        if (
            isset($args['mailer_source']) &&
            is_scalar($args['mailer_source']) &&
            '' !== (string) $args['mailer_source']
        ) {

            $conditions[] = 'mailer_source = %s';

            $values[] = sanitize_key(
                substr((string) $args['mailer_source'], 0, 100)
            );
        }

        // Search email metadata.
        if (
            isset($args['search']) &&
            is_scalar($args['search'])
        ) {

            $search = sanitize_text_field(
                substr((string) $args['search'], 0, 200)
            );

            if ('' !== $search) {

                $like = '%' . $wpdb->esc_like($search) . '%';

                $conditions[] = '(
                    sender LIKE %s
                    OR subject LIKE %s
                    OR recipients LIKE %s
                    OR source_plugin LIKE %s
                    OR form_id LIKE %s
                )';

                $values[] = $like;
                $values[] = $like;
                $values[] = $like;
                $values[] = $like;
                $values[] = $like;
            }
        }

        // Filter from a specific date.
        $date_from = $this->sanitize_date(
            isset($args['date_from'])
            ? $args['date_from']
            : ''
        );

        if ('' !== $date_from) {

            $conditions[] = 'attempted_at >= %s';

            $values[] = $date_from . ' 00:00:00';
        }

        // Filter through an inclusive ending date.
        $date_to = $this->sanitize_date(
            isset($args['date_to'])
            ? $args['date_to']
            : ''
        );

        if ('' !== $date_to) {

            $end_date = \DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $date_to
            );

            if (false !== $end_date) {

                $end_date = $end_date
                    ->modify('+1 day')
                    ->format('Y-m-d 00:00:00');

                $conditions[] = 'attempted_at < %s';

                $values[] = $end_date;
            }
        }

        return array(
            'sql' => implode(' AND ', $conditions),
            'values' => $values,
        );
    }

    /**
     * Validate a date in YYYY-MM-DD format.
     *
     * @param mixed $date Date value.
     * @return string
     */
    private function sanitize_date($date)
    {

        if (!is_scalar($date)) {
            return '';
        }

        $date = (string) $date;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return '';
        }

        $parts = explode('-', $date);

        if (
            !checkdate(
                (int) $parts[1],
                (int) $parts[2],
                (int) $parts[0]
            )
        ) {
            return '';
        }

        return $date;
    }
}