<?php
/**
 * MailRecord WordPress Privacy Integration
 *
 * Registers personal data exporters and erasers.
 *
 * @package MailRecord
 */

namespace MailRecord\Privacy;

if (!defined('ABSPATH')) {
    exit;
}

class PrivacyController
{

    /**
     * Maximum records processed per eraser request.
     *
     * @var int
     */
    const ITEMS_PER_PAGE = 50;

    /** Maximum accepted privacy-request page number.
     *
     * @var int
     */
    const MAX_PAGE = 100000;

    /** Maximum depth when traversing submitted JSON fields.
     *
     * @var int
     */
    const MAX_FIELD_DEPTH = 20;

    /**
     * Register WordPress privacy hooks.
     *
     * @return void
     */
    public static function register()
    {

        add_filter(
            'wp_privacy_personal_data_exporters',
            array(__CLASS__, 'register_exporter')
        );

        add_filter(
            'wp_privacy_personal_data_erasers',
            array(__CLASS__, 'register_eraser')
        );
    }

    /**
     * Register the MailRecord exporter.
     *
     * @param array $exporters Existing exporters.
     * @return array
     */
    public static function register_exporter($exporters)
    {

        $exporters['mailrecord'] = array(
            'exporter_friendly_name' => __(
                'MailRecord Form Submissions and Email Logs',
                'mailrecord'
            ),
            'callback' => array(
                __CLASS__,
                'export_personal_data',
            ),
        );

        return $exporters;
    }

    /**
     * Register the MailRecord eraser.
     *
     * @param array $erasers Existing erasers.
     * @return array
     */
    public static function register_eraser($erasers)
    {

        $erasers['mailrecord'] = array(
            'eraser_friendly_name' => __(
                'MailRecord Form Submissions and Email Logs',
                'mailrecord'
            ),
            'callback' => array(
                __CLASS__,
                'erase_personal_data',
            ),
        );

        return $erasers;
    }

    /**
     * Export personal data for an email address.
     *
     * @param string $email_address Email address.
     * @param int    $page          Page number.
     * @return array|\WP_Error
     */
    /**
     * Export personal data for an email address using bounded database batches.
     *
     * @param string $email_address Email address.
     * @param int    $page          Page number.
     * @return array|\WP_Error
     */
    public static function export_personal_data(
        $email_address,
        $page = 1
    ) {

        global $wpdb;

        if (!is_string($email_address)) {
            $email_address = '';
        }

        $email_address = sanitize_email(trim($email_address));

        if (!is_email($email_address)) {
            return new \WP_Error(
                'mailrecord_invalid_export_email',
                __('The email address provided for the privacy export is invalid.', 'mailrecord')
            );
        }

        $page = min(self::MAX_PAGE, max(1, absint($page)));
        $offset = ($page - 1) * self::ITEMS_PER_PAGE;
        $end_index = $offset + self::ITEMS_PER_PAGE;

        $submissions_table = $wpdb->prefix . 'mailrecord_submissions';
        $email_logs_table = $wpdb->prefix . 'mailrecord_email_logs';

        if (
            !self::is_valid_table_name($submissions_table)
            || !self::is_valid_table_name($email_logs_table)
        ) {
            return new \WP_Error(
                'mailrecord_invalid_privacy_table',
                __('MailRecord could not access its privacy data tables.', 'mailrecord')
            );
        }

        $items = array();
        $matched_count = 0;

        // Submission records are first in the export stream.
        $submission_result = self::collect_export_submission_items(
            $email_address,
            $submissions_table,
            $offset,
            $end_index,
            $items,
            $matched_count
        );

        if (is_wp_error($submission_result)) {
            return $submission_result;
        }

        // Only scan email logs if the requested page is not already full
        // and there is no known item beyond the requested page.
        if ($matched_count <= $end_index) {
            $email_result = self::collect_export_email_items(
                $email_address,
                $email_logs_table,
                $offset,
                $end_index,
                $items,
                $matched_count
            );

            if (is_wp_error($email_result)) {
                return $email_result;
            }
        }

        return array(
            'data' => $items,
            'done' => $matched_count <= $end_index,
        );
    }

    /**
     * Erase personal data associated with an email address.
     *
     * Matching submissions and their linked email logs are deleted.
     * Matching standalone email logs are also deleted.
     *
     * @param string $email_address Email address.
     * @param int    $page          Page number.
     * @return array|\WP_Error
     */
    /**
     * Erase personal data associated with an email address.
     *
     * Matching submissions and linked email logs are deleted.
     * Matching standalone email logs are also deleted.
     *
     * Each request processes at most ITEMS_PER_PAGE exact matches per
     * table. Successful deletions change the candidate set, so each
     * request starts from the lowest IDs again. Failed records remain
     * and are reported; successful records allow the next batch to
     * progress past them.
     *
     * @param string $email_address Email address.
     * @param int    $page          Page number (WordPress parameter).
     * @return array|\WP_Error
     */
    public static function erase_personal_data(
        $email_address,
        $page = 1
    ) {

        global $wpdb;

        if (!is_string($email_address)) {
            $email_address = '';
        }

        $email_address = sanitize_email(trim($email_address));

        if (!is_email($email_address)) {
            return new \WP_Error(
                'mailrecord_invalid_erase_email',
                __('The email address provided for personal data erasure is invalid.', 'mailrecord')
            );
        }

        $submissions_table = $wpdb->prefix . 'mailrecord_submissions';
        $email_logs_table = $wpdb->prefix . 'mailrecord_email_logs';

        if (
            !self::is_valid_table_name($submissions_table)
            || !self::is_valid_table_name($email_logs_table)
        ) {
            return new \WP_Error(
                'mailrecord_invalid_privacy_table',
                __('MailRecord could not access its privacy data tables.', 'mailrecord')
            );
        }

        $items_removed = false;
        $items_retained = false;
        $messages = array();

        // Gather up to one more exact match than the processing limit
        // so WordPress can be told whether another batch is needed.
        $matched_submissions = self::collect_matching_submission_ids(
            $email_address,
            $submissions_table,
            self::ITEMS_PER_PAGE + 1
        );

        if (is_wp_error($matched_submissions)) {
            return $matched_submissions;
        }

        $submission_batch = array_slice(
            $matched_submissions,
            0,
            self::ITEMS_PER_PAGE
        );

        try {
            $submission_deleter = new \MailRecord\Submissions\SubmissionDeleter();
        } catch (\Throwable $error) {
            return new \WP_Error(
                'mailrecord_privacy_submission_deleter_unavailable',
                __('MailRecord could not erase submissions during this privacy request.', 'mailrecord')
            );
        }

        foreach ($submission_batch as $submission_id) {
            try {
                $result = $submission_deleter->delete($submission_id, true);
            } catch (\Throwable $error) {
                $result = new \WP_Error('mailrecord_privacy_submission_delete_exception');
            }

            if (is_wp_error($result) || false === $result || 0 === $result) {
                $items_retained = true;
                $messages[] = sprintf(
                    __('MailRecord could not erase submission ID %d. The record may require manual review.', 'mailrecord'),
                    $submission_id
                );
                continue;
            }

            $items_removed = true;
        }

        // Re-query after submission deletion because related email logs
        // may have been removed as part of those operations.
        $matched_email_ids = self::collect_matching_email_ids(
            $email_address,
            $email_logs_table,
            self::ITEMS_PER_PAGE + 1
        );

        if (is_wp_error($matched_email_ids)) {
            return $matched_email_ids;
        }

        $email_batch = array_slice(
            $matched_email_ids,
            0,
            self::ITEMS_PER_PAGE
        );

        try {
            $email_deleter = new \MailRecord\Email\EmailDeleter();
        } catch (\Throwable $error) {
            return new \WP_Error(
                'mailrecord_privacy_email_deleter_unavailable',
                __('MailRecord could not erase email logs during this privacy request.', 'mailrecord')
            );
        }

        foreach ($email_batch as $email_log_id) {
            try {
                $result = $email_deleter->delete($email_log_id);
            } catch (\Throwable $error) {
                $result = new \WP_Error('mailrecord_privacy_email_delete_exception');
            }

            if (is_wp_error($result) || false === $result || 0 === $result) {
                $items_retained = true;
                $messages[] = sprintf(
                    __('MailRecord could not erase email log ID %d. The record may require manual review.', 'mailrecord'),
                    $email_log_id
                );
                continue;
            }

            $items_removed = true;
        }

        // If more than the batch limit was found, WordPress will call
        // again. Deleted rows disappear from the next search, allowing
        // the batch to progress. Failed rows are reported and remain.
        $more_submissions = count($matched_submissions) > self::ITEMS_PER_PAGE;
        $more_emails = count($matched_email_ids) > self::ITEMS_PER_PAGE;

        $no_progress_due_to_errors = (
            !$items_removed &&
            $items_retained
        );

        return array(
            'items_removed' => $items_removed,
            'items_retained' => $items_retained,
            'messages' => $messages,
            'done' => (
                (!$more_submissions && !$more_emails)
                || $no_progress_due_to_errors
            ),
        );
    }

    /**
     * Retrieve candidate submissions containing the email string.
     *
     * Exact matches are checked separately in decoded JSON.
     *
     * @param string $email_address Email address.
     * @param string $table_name    Table name.
     * @return array|\WP_Error
     */
    /**
     * Retrieve a bounded candidate batch of submission records.
     *
     * @param string $email_address Email address.
     * @param string $table_name Table name.
     * @param int $offset Batch offset.
     * @param int $limit Batch size.
     * @return array|\WP_Error
     */
    private static function get_submission_candidates(
        $email_address,
        $table_name,
        $offset = 0,
        $limit = 200
    ) {
        global $wpdb;

        if (!self::is_valid_table_name($table_name)) {
            return new \WP_Error(
                'mailrecord_invalid_submission_table',
                __('MailRecord could not access submission data for the privacy request.', 'mailrecord')
            );
        }

        $offset = max(0, absint($offset));
        $limit = min(250, max(1, absint($limit)));
        $like = '%' . $wpdb->esc_like($email_address) . '%';

        $sql = $wpdb->prepare(
            "SELECT id, source_plugin, form_id, form_name, submission_status, submitted_at, page_url, submitted_data
            FROM {$table_name}
            WHERE submitted_data LIKE %s
            ORDER BY id ASC
            LIMIT %d OFFSET %d",
            $like,
            $limit,
            $offset
        );

        $wpdb->last_error = '';
        $records = $wpdb->get_results($sql, ARRAY_A);

        if (false === $records || !empty($wpdb->last_error)) {
            return new \WP_Error(
                'mailrecord_submission_privacy_query_failed',
                __('MailRecord could not retrieve submissions for the privacy request.', 'mailrecord')
            );
        }

        return is_array($records) ? $records : array();
    }

    /**
     * Retrieve a bounded candidate batch of email logs.
     *
     * @param string $email_address Email address.
     * @param string $table_name Table name.
     * @param int $offset Batch offset.
     * @param int $limit Batch size.
     * @return array|\WP_Error
     */
    private static function get_email_candidates(
        $email_address,
        $table_name,
        $offset = 0,
        $limit = 200
    ) {
        global $wpdb;

        if (!self::is_valid_table_name($table_name)) {
            return new \WP_Error(
                'mailrecord_invalid_email_table',
                __('MailRecord could not access email data for the privacy request.', 'mailrecord')
            );
        }

        $offset = max(0, absint($offset));
        $limit = min(250, max(1, absint($limit)));
        $like = '%' . $wpdb->esc_like($email_address) . '%';

        $sql = $wpdb->prepare(
            "SELECT id, sender, recipients, cc_bcc, subject, status, mailer_source, attempted_at, error_message, completed_at
            FROM {$table_name}
            WHERE sender = %s
            OR recipients LIKE %s
            OR cc_bcc LIKE %s
            ORDER BY id ASC
            LIMIT %d OFFSET %d",
            $email_address,
            $like,
            $like,
            $limit,
            $offset
        );

        $wpdb->last_error = '';
        $records = $wpdb->get_results($sql, ARRAY_A);

        if (false === $records || !empty($wpdb->last_error)) {
            return new \WP_Error(
                'mailrecord_email_privacy_query_failed',
                __('MailRecord could not retrieve email logs for the privacy request.', 'mailrecord')
            );
        }

        return is_array($records) ? $records : array();
    }

    /**
     * Validate a WordPress database table identifier.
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
     * Collect a page of exact-match submission export items.
     *
     * Candidate batches are bounded and only the requested page is held
     * in memory. The exact email comparison avoids LIKE false positives.
     *
     * @param string $email_address Email address.
     * @param string $table_name Table name.
     * @param int $page_offset Export offset.
     * @param int $page_end Export end index.
     * @param array $items Items output.
     * @param int $matched_count Exact matches seen across both tables.
     * @return true|\WP_Error
     */
    private static function collect_export_submission_items(
        $email_address,
        $table_name,
        $page_offset,
        $page_end,
        &$items,
        &$matched_count
    ) {
        $batch_size = 200;
        $candidate_offset = 0;

        do {
            $records = self::get_submission_candidates(
                $email_address,
                $table_name,
                $candidate_offset,
                $batch_size
            );

            if (is_wp_error($records)) {
                return $records;
            }

            foreach ($records as $record) {
                if (!is_array($record) || empty($record['id'])) {
                    continue;
                }

                $submitted_data = self::decode_json_array(
                    isset($record['submitted_data']) ? $record['submitted_data'] : ''
                );

                if (!self::contains_email($submitted_data, $email_address)) {
                    continue;
                }

                if ($matched_count >= $page_offset && $matched_count < $page_end) {
                    $data = array(
                        array('name' => __('Submission ID', 'mailrecord'), 'value' => (string) absint($record['id'])),
                        array('name' => __('Form Plugin', 'mailrecord'), 'value' => isset($record['source_plugin']) ? (string) $record['source_plugin'] : ''),
                        array('name' => __('Form ID', 'mailrecord'), 'value' => isset($record['form_id']) ? (string) $record['form_id'] : ''),
                        array('name' => __('Form Name', 'mailrecord'), 'value' => isset($record['form_name']) ? (string) $record['form_name'] : ''),
                        array('name' => __('Submission Status', 'mailrecord'), 'value' => isset($record['submission_status']) ? (string) $record['submission_status'] : ''),
                        array('name' => __('Submitted At', 'mailrecord'), 'value' => isset($record['submitted_at']) ? (string) $record['submitted_at'] : ''),
                    );

                    if (!empty($record['page_url'])) {
                        $data[] = array(
                            'name' => __('Page URL', 'mailrecord'),
                            'value' => (string) $record['page_url'],
                        );
                    }

                    self::append_submission_fields($submitted_data, $data);

                    $items[] = array(
                        'group_id' => 'mailrecord-submissions',
                        'group_label' => __('MailRecord Form Submissions', 'mailrecord'),
                        'item_id' => 'mailrecord-submission-' . absint($record['id']),
                        'data' => $data,
                    );
                }

                $matched_count++;

                if ($matched_count > $page_end) {
                    return true;
                }
            }

            $candidate_offset += count($records);
        } while (count($records) === $batch_size);

        return true;
    }

    /**
     * Collect a page of exact-match email export items.
     *
     * @param string $email_address Email address.
     * @param string $table_name Table name.
     * @param int $page_offset Export offset.
     * @param int $page_end Export end index.
     * @param array $items Items output.
     * @param int $matched_count Exact matches seen.
     * @return true|\WP_Error
     */
    private static function collect_export_email_items(
        $email_address,
        $table_name,
        $page_offset,
        $page_end,
        &$items,
        &$matched_count
    ) {
        $batch_size = 200;
        $candidate_offset = 0;

        do {
            $records = self::get_email_candidates(
                $email_address,
                $table_name,
                $candidate_offset,
                $batch_size
            );

            if (is_wp_error($records)) {
                return $records;
            }

            foreach ($records as $record) {
                if (!is_array($record) || empty($record['id'])) {
                    continue;
                }

                if (!self::email_record_matches($record, $email_address)) {
                    continue;
                }

                if ($matched_count >= $page_offset && $matched_count < $page_end) {
                    $recipients = self::decode_json_array(
                        isset($record['recipients']) ? $record['recipients'] : ''
                    );
                    $cc_bcc = self::decode_json_array(
                        isset($record['cc_bcc']) ? $record['cc_bcc'] : ''
                    );

                    $data = array(
                        array('name' => __('Email Log ID', 'mailrecord'), 'value' => (string) absint($record['id'])),
                        array('name' => __('Sender', 'mailrecord'), 'value' => isset($record['sender']) ? (string) $record['sender'] : ''),
                        array('name' => __('Recipients', 'mailrecord'), 'value' => self::format_export_value($recipients)),
                        array('name' => __('Subject', 'mailrecord'), 'value' => isset($record['subject']) ? (string) $record['subject'] : ''),
                        array('name' => __('Email Status', 'mailrecord'), 'value' => isset($record['status']) ? (string) $record['status'] : ''),
                        array('name' => __('Mailer Source', 'mailrecord'), 'value' => isset($record['mailer_source']) ? (string) $record['mailer_source'] : ''),
                        array('name' => __('Attempted At', 'mailrecord'), 'value' => isset($record['attempted_at']) ? (string) $record['attempted_at'] : ''),
                    );

                    if (!empty($cc_bcc)) {
                        $data[] = array(
                            'name' => __('CC and BCC', 'mailrecord'),
                            'value' => self::format_export_value($cc_bcc),
                        );
                    }

                    if (!empty($record['error_message'])) {
                        $data[] = array(
                            'name' => __('Error Message', 'mailrecord'),
                            'value' => (string) $record['error_message'],
                        );
                    }

                    if (!empty($record['completed_at'])) {
                        $data[] = array(
                            'name' => __('Completed At', 'mailrecord'),
                            'value' => (string) $record['completed_at'],
                        );
                    }

                    $items[] = array(
                        'group_id' => 'mailrecord-email-logs',
                        'group_label' => __('MailRecord Email Logs', 'mailrecord'),
                        'item_id' => 'mailrecord-email-' . absint($record['id']),
                        'data' => $data,
                    );
                }

                $matched_count++;

                if ($matched_count > $page_end) {
                    return true;
                }
            }

            $candidate_offset += count($records);
        } while (count($records) === $batch_size);

        return true;
    }

    /**
     * Find exact-match submission IDs, stopping at the requested limit.
     *
     * @param string $email_address Email address.
     * @param string $table_name Table name.
     * @param int $limit Maximum matches to return.
     * @return array|\WP_Error
     */
    private static function collect_matching_submission_ids(
        $email_address,
        $table_name,
        $limit
    ) {
        $ids = array();
        $batch_size = 200;
        $offset = 0;

        do {
            $records = self::get_submission_candidates(
                $email_address,
                $table_name,
                $offset,
                $batch_size
            );

            if (is_wp_error($records)) {
                return $records;
            }

            foreach ($records as $record) {
                if (!is_array($record) || empty($record['id'])) {
                    continue;
                }

                $fields = self::decode_json_array(
                    isset($record['submitted_data']) ? $record['submitted_data'] : ''
                );

                if (self::contains_email($fields, $email_address)) {
                    $ids[] = absint($record['id']);
                    if (count($ids) >= $limit) {
                        return $ids;
                    }
                }
            }

            $offset += count($records);
        } while (count($records) === $batch_size);

        return $ids;
    }

    /**
     * Find exact-match email-log IDs, stopping at the requested limit.
     *
     * @param string $email_address Email address.
     * @param string $table_name Table name.
     * @param int $limit Maximum matches to return.
     * @return array|\WP_Error
     */
    private static function collect_matching_email_ids(
        $email_address,
        $table_name,
        $limit
    ) {
        $ids = array();
        $batch_size = 200;
        $offset = 0;

        do {
            $records = self::get_email_candidates(
                $email_address,
                $table_name,
                $offset,
                $batch_size
            );

            if (is_wp_error($records)) {
                return $records;
            }

            foreach ($records as $record) {
                if (!is_array($record) || empty($record['id'])) {
                    continue;
                }

                if (self::email_record_matches($record, $email_address)) {
                    $ids[] = absint($record['id']);
                    if (count($ids) >= $limit) {
                        return $ids;
                    }
                }
            }

            $offset += count($records);
        } while (count($records) === $batch_size);

        return $ids;
    }

    /**
     * Check whether an email log matches an exact email address.
     *
     * @param array  $record        Email record.
     * @param string $email_address Email address.
     * @return bool
     */
    private static function email_record_matches(
        $record,
        $email_address
    ) {

        $sender_matches = (
            isset($record['sender']) &&
            is_string($record['sender']) &&
            0 === strcasecmp(
                trim($record['sender']),
                $email_address
            )
        );

        $recipients = self::decode_json_array(
            isset($record['recipients'])
            ? $record['recipients']
            : ''
        );

        $cc_bcc = self::decode_json_array(
            isset($record['cc_bcc'])
            ? $record['cc_bcc']
            : ''
        );

        return $sender_matches ||
            self::contains_email($recipients, $email_address) ||
            self::contains_email($cc_bcc, $email_address);
    }

    /**
     * Check recursively for an exact email address.
     *
     * @param mixed  $value         Value.
     * @param string $email_address Email address.
     * @return bool
     */
    private static function contains_email(
        $value,
        $email_address,
        $depth = 0
    ) {

        // Malformed or deeply nested JSON must not cause excessive recursion.
        if ($depth >= self::MAX_FIELD_DEPTH) {
            return false;
        }

        if (is_array($value)) {

            foreach ($value as $item) {

                if (
                    self::contains_email(
                        $item,
                        $email_address,
                        $depth + 1
                    )
                ) {
                    return true;
                }
            }

            return false;
        }

        if (!is_string($value)) {
            return false;
        }

        return 0 === strcasecmp(
            trim($value),
            $email_address
        );
    }

    /**
     * Decode a JSON string to an array.
     *
     * @param mixed $value JSON string.
     * @return array
     */
    private static function decode_json_array($value)
    {

        if (
            !is_string($value) ||
            '' === $value
        ) {
            return array();
        }

        $decoded = json_decode(
            $value,
            true,
            self::MAX_FIELD_DEPTH
        );

        return is_array($decoded)
            ? $decoded
            : array();
    }

    /**
     * Append submitted form fields to export data.
     *
     * @param array  $fields Submitted fields.
     * @param array  $data   Export data.
     * @param string $prefix Prefix.
     * @return void
     */
    private static function append_submission_fields(
        $fields,
        &$data,
        $prefix = '',
        $depth = 0
    ) {

        if ($depth >= self::MAX_FIELD_DEPTH || !is_array($fields)) {
            return;
        }

        foreach ($fields as $key => $value) {

            $field_name = (string) $key;

            if ('' !== $prefix) {
                $field_name = $prefix . '.' . $field_name;
            }

            if (is_array($value)) {

                self::append_submission_fields(
                    $value,
                    $data,
                    $field_name,
                    $depth + 1
                );

                continue;
            }

            if (
                !is_scalar($value) &&
                null !== $value
            ) {
                continue;
            }

            $field_value = null === $value
                ? ''
                : (string) $value;

            if (strlen($field_value) > 100000) {
                $field_value = substr($field_value, 0, 100000);
            }

            $data[] = array(
                'name' => sprintf(
                    __('Submitted Field: %s', 'mailrecord'),
                    $field_name
                ),
                'value' => $field_value,
            );
        }
    }

    /**
     * Format an export value.
     *
     * @param mixed $value Value.
     * @return string
     */
    private static function format_export_value($value)
    {

        if (is_array($value)) {

            $json = wp_json_encode(
                $value,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            );

            return is_string($json)
                ? $json
                : '';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return '';
    }
}