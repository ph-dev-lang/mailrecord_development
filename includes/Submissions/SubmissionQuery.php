<?php
/**
 * MailRecord Submission Query
 *
 * Retrieves, searches and filters saved submissions.
 *
 * @package MailRecord
 */

namespace MailRecord\Submissions;

if (!defined('ABSPATH')) {
    exit;
}

class SubmissionQuery
{
    /** Maximum search string length. */
    const MAX_SEARCH_LENGTH = 200;

    /** Maximum form ID filter length. */
    const MAX_FORM_ID_LENGTH = 191;

    /** Maximum page number accepted. */
    const MAX_PAGE = 100000;

    /** Maximum rows per page. */
    const MAX_PER_PAGE = 100;

    /**
     * Retrieve one submission by its database ID.
     *
     * @param int $submission_id Submission database ID.
     * @return array|null Submission data or null if not found/error.
     */
    public function get_by_id($submission_id)
    {
        global $wpdb;

        if (!is_scalar($submission_id)) {
            return null;
        }

        $submission_id = absint($submission_id);
        if (0 === $submission_id) {
            return null;
        }

        $table_name = $wpdb->prefix . 'mailrecord_submissions';
        $sql = $wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE id = %d LIMIT 1",
            $submission_id
        );

        $result = $wpdb->get_row($sql, ARRAY_A);
        return is_array($result) ? $result : null;
    }

    /**
     * Retrieve multiple submissions.
     *
     * Supported filters: source_plugin, form_id, submission_status, search,
     * per_page, page, orderby and order.
     *
     * @param array $args Query arguments.
     * @return array
     */
    public function get_many($args = array())
    {
        global $wpdb;

        if (!is_array($args)) {
            $args = array();
        }

        $defaults = array(
            'source_plugin' => '',
            'form_id' => '',
            'submission_status' => '',
            'search' => '',
            'per_page' => 20,
            'page' => 1,
            'orderby' => 'submitted_at',
            'order' => 'DESC',
        );
        $args = wp_parse_args($args, $defaults);
        $where = $this->build_where($args);

        // Column identifiers cannot be parameterized; use a strict allowlist.
        $allowed_orderby = array('id', 'submitted_at', 'created_at');
        $orderby = is_scalar($args['orderby']) ? sanitize_key((string) $args['orderby']) : 'submitted_at';
        if (!in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'submitted_at';
        }

        $order = is_scalar($args['order']) ? strtoupper((string) $args['order']) : 'DESC';
        if (!in_array($order, array('ASC', 'DESC'), true)) {
            $order = 'DESC';
        }

        $per_page = is_scalar($args['per_page']) ? absint($args['per_page']) : 20;
        if (0 === $per_page) {
            $per_page = 20;
        }
        $per_page = min(self::MAX_PER_PAGE, $per_page);

        $page = is_scalar($args['page']) ? absint($args['page']) : 1;
        if (0 === $page) {
            $page = 1;
        }
        $page = min(self::MAX_PAGE, $page);
        $offset = ($page - 1) * $per_page;

        $table_name = $wpdb->prefix . 'mailrecord_submissions';
        // ID is a deterministic tie-breaker for rows with equal timestamps.
        $secondary_order = ('id' === $orderby) ? '' : ', id ' . $order;
        $sql = "SELECT * FROM {$table_name}
                WHERE {$where['sql']}
                ORDER BY {$orderby} {$order}{$secondary_order}
                LIMIT %d OFFSET %d";

        $prepare_values = array_merge($where['values'], array($per_page, $offset));
        $prepared_sql = $wpdb->prepare($sql, $prepare_values);
        $results = $wpdb->get_results($prepared_sql, ARRAY_A);

        return is_array($results) ? $results : array();
    }

    /**
     * Count submissions matching the supplied filters.
     *
     * @param array $args Query filters.
     * @return int
     */
    public function count($args = array())
    {
        global $wpdb;

        if (!is_array($args)) {
            $args = array();
        }
        $where = $this->build_where($args);
        $table_name = $wpdb->prefix . 'mailrecord_submissions';
        $sql = "SELECT COUNT(*) FROM {$table_name} WHERE {$where['sql']}";

        if (!empty($where['values'])) {
            $sql = $wpdb->prepare($sql, $where['values']);
        }

        $count = $wpdb->get_var($sql);
        return (null === $count || false === $count) ? 0 : max(0, (int) $count);
    }

    /**
     * Build safe SQL conditions from supplied filters.
     *
     * @param array $args Query arguments.
     * @return array
     */
    private function build_where($args)
    {
        global $wpdb;

        if (!is_array($args)) {
            $args = array();
        }

        $conditions = array('1=1');
        $values = array();

        // Filter by source plugin, with a bounded scalar value.
        if (isset($args['source_plugin']) && is_scalar($args['source_plugin'])) {
            $source_plugin = sanitize_key((string) $args['source_plugin']);
            if ('' !== $source_plugin && strlen($source_plugin) <= 100) {
                $conditions[] = 'source_plugin = %s';
                $values[] = $source_plugin;
            }
        }

        // Filter by form ID.
        if (isset($args['form_id']) && is_scalar($args['form_id'])) {
            $form_id = sanitize_text_field((string) $args['form_id']);
            if ('' !== $form_id) {
                $form_id = substr($form_id, 0, self::MAX_FORM_ID_LENGTH);
                $conditions[] = 'form_id = %s';
                $values[] = $form_id;
            }
        }

        // Only recognized statuses are accepted.
        $allowed_statuses = array('received', 'pending', 'spam', 'failed');
        if (isset($args['submission_status']) && is_scalar($args['submission_status'])) {
            $status = sanitize_key((string) $args['submission_status']);
            if (in_array($status, $allowed_statuses, true)) {
                $conditions[] = 'submission_status = %s';
                $values[] = $status;
            }
        }

        // Search only bounded, sanitized text. esc_like is applied before prepare.
        if (isset($args['search']) && is_scalar($args['search'])) {
            $search = sanitize_text_field((string) $args['search']);
            if ('' !== $search) {
                $search = substr($search, 0, self::MAX_SEARCH_LENGTH);
                $like = '%' . $wpdb->esc_like($search) . '%';
                $conditions[] = '(form_name LIKE %s OR form_id LIKE %s OR source_plugin LIKE %s OR source_entry_id LIKE %s)';
                $values[] = $like;
                $values[] = $like;
                $values[] = $like;
                $values[] = $like;
            }
        }

        return array('sql' => implode(' AND ', $conditions), 'values' => $values);
    }
}