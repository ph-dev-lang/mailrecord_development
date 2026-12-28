<?php
/**
 * MailRecord Submission Repository
 *
 * Saves sanitized form submissions to the database.
 *
 * @package MailRecord
 */

namespace MailRecord\Submissions;

if (!defined('ABSPATH')) {
    exit;
}

class SubmissionRepository
{

    /** Maximum encoded submitted-data size (1 MiB). */
    const MAX_SUBMITTED_DATA_BYTES = 1048576;

    /** Maximum lengths matching the database schema. */
    const MAX_SOURCE_PLUGIN_LENGTH = 100;
    const MAX_FORM_ID_LENGTH = 191;
    const MAX_FORM_NAME_LENGTH = 255;
    const MAX_SOURCE_ENTRY_ID_LENGTH = 191;
    const MAX_PAGE_URL_LENGTH = 2048;

    /**
     * Save a form submission.
     *
     * @param array $submission Submission information.
     * @return int|\WP_Error Inserted record ID or an error.
     */
    public function create($submission)
    {

        global $wpdb;

        // Validate submission information.
        if (!is_array($submission)) {
            return new \WP_Error(
                'mailrecord_invalid_submission',
                __('Invalid submission information.', 'mailrecord')
            );
        }

        // Check required fields.
        if (
            !isset($submission['source_plugin']) ||
            !is_scalar($submission['source_plugin']) ||
            !isset($submission['form_id']) ||
            !is_scalar($submission['form_id']) ||
            !isset($submission['submitted_data']) ||
            !is_array($submission['submitted_data'])
        ) {
            return new \WP_Error(
                'mailrecord_missing_submission_data',
                __('Required submission information is missing.', 'mailrecord')
            );
        }

        // Clean the source plugin identifier.
        $source_plugin = sanitize_key(
            (string) $submission['source_plugin']
        );

        // Clean the form ID.
        $form_id = sanitize_text_field(
            (string) $submission['form_id']
        );

        if (
            '' === $source_plugin ||
            '' === $form_id ||
            strlen($source_plugin) > self::MAX_SOURCE_PLUGIN_LENGTH ||
            strlen($form_id) > self::MAX_FORM_ID_LENGTH
        ) {
            return new \WP_Error(
                'mailrecord_invalid_submission_identifier',
                __('The form or source plugin identifier is invalid.', 'mailrecord')
            );
        }

        // Clean the form name.
        $form_name = '';

        if (
            isset($submission['form_name']) &&
            is_scalar($submission['form_name'])
        ) {
            $form_name = sanitize_text_field(
                (string) $submission['form_name']
            );

            if (strlen($form_name) > self::MAX_FORM_NAME_LENGTH) {
                $form_name = substr($form_name, 0, self::MAX_FORM_NAME_LENGTH);
            }
        }

        // Clean the external entry ID.
        $source_entry_id = null;

        if (
            isset($submission['source_entry_id']) &&
            is_scalar($submission['source_entry_id'])
        ) {
            $source_entry_id = sanitize_text_field(
                (string) $submission['source_entry_id']
            );

            if (strlen($source_entry_id) > self::MAX_SOURCE_ENTRY_ID_LENGTH) {
                return new \WP_Error(
                    'mailrecord_invalid_source_entry_id',
                    __('The submission entry identifier is too long.', 'mailrecord')
                );
            }
        }

        if ('' === $source_entry_id) {
            $source_entry_id = null;
        }

        /*
         * Generate a stable hash when the integration
         * provides a reliable external entry ID.
         */
        $source_entry_hash = null;

        if (null !== $source_entry_id) {

            $source_entry_hash = hash(
                'sha256',
                $source_plugin . "\0" . $form_id . "\0" . $source_entry_id
            );

            // Check whether this entry has already been recorded.
            $existing_id = $this->find_existing_submission(
                $source_entry_hash
            );

            if (is_wp_error($existing_id)) {
                return $existing_id;
            }

            if (null !== $existing_id) {
                return $existing_id;
            }
        }

        // Clean the page URL.
        $page_url = null;

        if (
            isset($submission['page_url']) &&
            is_scalar($submission['page_url'])
        ) {
            $page_url = esc_url_raw(
                (string) $submission['page_url']
            );

            if (strlen($page_url) > self::MAX_PAGE_URL_LENGTH) {
                $page_url = substr($page_url, 0, self::MAX_PAGE_URL_LENGTH);
            }
        }

        if ('' === $page_url) {
            $page_url = null;
        }

        // Clean the submission status.
        $allowed_statuses = array(
            'received',
            'pending',
            'spam',
            'failed',
        );

        $submission_status = 'received';

        if (
            isset($submission['submission_status']) &&
            is_scalar($submission['submission_status'])
        ) {

            $requested_status = sanitize_key(
                (string) $submission['submission_status']
            );

            if (
                in_array(
                    $requested_status,
                    $allowed_statuses,
                    true
                )
            ) {
                $submission_status = $requested_status;
            }
        }

        // Sanitize submitted fields before storing.
        $cleaned_data = \MailRecord\Privacy\SubmissionDataSanitizer::sanitize_submission_data(
            $submission['submitted_data']
        );

        // Convert the cleaned information into JSON.
        $encoded_data = wp_json_encode($cleaned_data);

        if (false === $encoded_data) {
            return new \WP_Error(
                'mailrecord_json_encoding_failed',
                __('The submission data could not be processed.', 'mailrecord')
            );
        }

        // Reject unexpectedly large payloads before database storage.
        if (strlen($encoded_data) > self::MAX_SUBMITTED_DATA_BYTES) {
            return new \WP_Error(
                'mailrecord_submission_data_too_large',
                __('The submission data is too large to store.', 'mailrecord')
            );
        }

        // Get the submissions database table.
        $table_name = $wpdb->prefix . 'mailrecord_submissions';

        // Get the current WordPress date and time.
        $current_time = current_time('mysql');

        // Prepare the database record.
        $record = array(
            'source_plugin' => $source_plugin,
            'form_id' => $form_id,
            'form_name' => $form_name,
            'source_entry_id' => $source_entry_id,
            'source_entry_hash' => $source_entry_hash,
            'page_url' => $page_url,
            'submitted_data' => $encoded_data,
            'submission_status' => $submission_status,
            'submitted_at' => $current_time,
            'created_at' => $current_time,
        );

        // Insert the submission into the database.
        $result = $wpdb->insert(
            $table_name,
            $record,
            array(
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            )
        );

        // Handle a database insertion failure.
        if (false === $result) {

            /*
             * A repeated request could have inserted the same
             * entry between our initial check and this insert.
             *
             * Check the unique hash again to handle that case.
             */
            if (null !== $source_entry_hash) {

                $existing_id = $this->find_existing_submission(
                    $source_entry_hash
                );

                if (is_wp_error($existing_id)) {
                    return $existing_id;
                }

                if (null !== $existing_id) {
                    return $existing_id;
                }
            }

            return new \WP_Error(
                'mailrecord_submission_save_failed',
                __('The submission could not be saved.', 'mailrecord')
            );
        }

        // Return the newly created database ID.
        return (int) $wpdb->insert_id;
    }

    /**
     * Find an existing submission using its unique hash.
     *
     * @param string $source_entry_hash Submission identity hash.
     * @return int|null|\WP_Error Existing ID, null, or an error.
     */
    private function find_existing_submission($source_entry_hash)
    {

        global $wpdb;

        if (
            !is_string($source_entry_hash) ||
            !preg_match('/^[a-f0-9]{64}$/', $source_entry_hash)
        ) {
            return new \WP_Error(
                'mailrecord_invalid_submission_hash',
                __('The submission identity is invalid.', 'mailrecord')
            );
        }

        $table_name = $wpdb->prefix . 'mailrecord_submissions';

        $sql = $wpdb->prepare(
            "SELECT id
            FROM {$table_name}
            WHERE source_entry_hash = %s
            LIMIT 1",
            $source_entry_hash
        );

        $existing_id = $wpdb->get_var($sql);

        if (null === $existing_id && '' !== $wpdb->last_error) {
            return new \WP_Error(
                'mailrecord_submission_lookup_failed',
                __('Could not check for an existing submission.', 'mailrecord')
            );
        }

        if (null === $existing_id) {
            return null;
        }

        return (int) $existing_id;
    }
}