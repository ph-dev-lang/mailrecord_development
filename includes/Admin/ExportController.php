<?php
/**
 * MailRecord Export Controller
 *
 * Exports submissions and email activity as CSV files.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class ExportController
{

    /**
     * Number of records retrieved per database query.
     *
     * @var int
     */
    const EXPORT_BATCH_SIZE = 100;

    /**
     * Register CSV export actions.
     *
     * @return void
     */
    public static function register()
    {

        // Register submission export.
        add_action(
            'admin_post_mailrecord_export_submissions',
            array(__CLASS__, 'export_submissions')
        );

        // Register email activity export.
        add_action(
            'admin_post_mailrecord_export_email_logs',
            array(__CLASS__, 'export_email_logs')
        );
    }

    /**
     * Export all recorded submissions.
     *
     * @return void
     */
    public static function export_submissions()
    {

        // Check user permissions and request nonce.
        self::authorize_export(
            'mailrecord_export_submissions'
        );

        // Open the CSV output stream.
        $handle = fopen('php://output', 'w');

        if (false === $handle) {

            wp_die(
                esc_html__(
                    'Could not generate the submissions export.',
                    'mailrecord'
                )
            );
        }

        // Prepare the CSV download.
        self::prepare_download('mailrecord-submissions');

        // Add a UTF-8 BOM for spreadsheet compatibility.
        fwrite($handle, "\xEF\xBB\xBF");

        // Write CSV column headings.
        self::write_csv_row(
            $handle,
            array(
                'Submission ID',
                'Source Plugin',
                'Form ID',
                'Form Name',
                'Source Entry ID',
                'Page URL',
                'Submission Status',
                'Submitted Data',
                'Submitted At',
                'Created At',
            )
        );

        // Initialize the submission query.
        try {
            $query = new \MailRecord\Submissions\SubmissionQuery();
        } catch (\Throwable $error) {
            fclose($handle);
            wp_die(esc_html__('Could not generate the submissions export.', 'mailrecord'));
        }

        $page = 1;

        // Export records in batches to limit memory usage.
        do {

            try {
                $records = $query->get_many(
                    array(
                        'per_page' => self::EXPORT_BATCH_SIZE,
                        'page' => $page,
                        'orderby' => 'id',
                        'order' => 'DESC',
                    )
                );
            } catch (\Throwable $error) {
                fclose($handle);
                wp_die(esc_html__('The submissions export could not be completed.', 'mailrecord'));
            }

            if (is_wp_error($records) || !is_array($records) || empty($records)) {
                break;
            }

            foreach ($records as $record) {
                if (!is_array($record)) {
                    continue;
                }

                self::write_csv_row(
                    $handle,
                    array(
                        isset($record['id'])
                        ? $record['id']
                        : '',
                        isset($record['source_plugin'])
                        ? $record['source_plugin']
                        : '',
                        isset($record['form_id'])
                        ? $record['form_id']
                        : '',
                        isset($record['form_name'])
                        ? $record['form_name']
                        : '',
                        isset($record['source_entry_id'])
                        ? $record['source_entry_id']
                        : '',
                        isset($record['page_url'])
                        ? $record['page_url']
                        : '',
                        isset($record['submission_status'])
                        ? $record['submission_status']
                        : '',
                        isset($record['submitted_data'])
                        ? $record['submitted_data']
                        : '',
                        isset($record['submitted_at'])
                        ? $record['submitted_at']
                        : '',
                        isset($record['created_at'])
                        ? $record['created_at']
                        : '',
                    )
                );
            }

            $page++;

        } while (
            count($records) === self::EXPORT_BATCH_SIZE
        );

        // Finish the CSV download.
        fclose($handle);

        exit;
    }

    /**
     * Export all recorded outgoing email activity.
     *
     * @return void
     */
    public static function export_email_logs()
    {

        // Check user permissions and request nonce.
        self::authorize_export(
            'mailrecord_export_email_logs'
        );

        // Open the CSV output stream.
        $handle = fopen('php://output', 'w');

        if (false === $handle) {

            wp_die(
                esc_html__(
                    'Could not generate the email export.',
                    'mailrecord'
                )
            );
        }

        // Prepare the CSV download.
        self::prepare_download('mailrecord-email-logs');

        // Add a UTF-8 BOM for spreadsheet compatibility.
        fwrite($handle, "\xEF\xBB\xBF");

        // Write CSV column headings.
        self::write_csv_row(
            $handle,
            array(
                'Email Log ID',
                'Submission ID',
                'Source Plugin',
                'Form ID',
                'Sender',
                'Recipients',
                'CC and BCC',
                'Subject',
                'Status',
                'Error Message',
                'Mailer Source',
                'Attempted At',
                'Completed At',
                'Created At',
            )
        );

        // Initialize the email query.
        try {
            $query = new \MailRecord\Email\EmailQuery();
        } catch (\Throwable $error) {
            fclose($handle);
            wp_die(esc_html__('Could not generate the email export.', 'mailrecord'));
        }

        $page = 1;

        // Export records in batches.
        do {

            try {
                $records = $query->get_many(
                    array(
                        'per_page' => self::EXPORT_BATCH_SIZE,
                        'page' => $page,
                        'orderby' => 'id',
                        'order' => 'DESC',
                    )
                );
            } catch (\Throwable $error) {
                fclose($handle);
                wp_die(esc_html__('The email export could not be completed.', 'mailrecord'));
            }

            if (is_wp_error($records) || !is_array($records) || empty($records)) {
                break;
            }

            foreach ($records as $record) {
                if (!is_array($record)) {
                    continue;
                }

                self::write_csv_row(
                    $handle,
                    array(
                        isset($record['id'])
                        ? $record['id']
                        : '',
                        isset($record['submission_id'])
                        ? $record['submission_id']
                        : '',
                        isset($record['source_plugin'])
                        ? $record['source_plugin']
                        : '',
                        isset($record['form_id'])
                        ? $record['form_id']
                        : '',
                        isset($record['sender'])
                        ? $record['sender']
                        : '',
                        isset($record['recipients'])
                        ? $record['recipients']
                        : '',
                        isset($record['cc_bcc'])
                        ? $record['cc_bcc']
                        : '',
                        isset($record['subject'])
                        ? $record['subject']
                        : '',
                        isset($record['status'])
                        ? $record['status']
                        : '',
                        isset($record['error_message'])
                        ? $record['error_message']
                        : '',
                        isset($record['mailer_source'])
                        ? $record['mailer_source']
                        : '',
                        isset($record['attempted_at'])
                        ? $record['attempted_at']
                        : '',
                        isset($record['completed_at'])
                        ? $record['completed_at']
                        : '',
                        isset($record['created_at'])
                        ? $record['created_at']
                        : '',
                    )
                );
            }

            $page++;

        } while (
            count($records) === self::EXPORT_BATCH_SIZE
        );

        // Finish the CSV download.
        fclose($handle);

        exit;
    }

    /**
     * Check export permissions and verify the nonce.
     *
     * @param string $nonce_action Expected nonce action.
     * @return void
     */
    private static function authorize_export($nonce_action)
    {

        // Only administrators can export MailRecord data.
        if (!current_user_can('manage_options')) {

            wp_die(
                esc_html__(
                    'You do not have permission to export MailRecord data.',
                    'mailrecord'
                )
            );
        }

        // Verify the export request nonce.
        check_admin_referer($nonce_action);
    }

    /**
     * Prepare CSV download headers.
     *
     * @param string $filename Download filename without extension.
     * @return void
     */
    private static function prepare_download($filename)
    {

        // Prevent cached export responses.
        nocache_headers();

        // Set CSV content type.
        header(
            'Content-Type: text/csv; charset=utf-8'
        );

        // Provide a dated download filename.
        header(
            'Content-Disposition: attachment; filename="'
            . $filename
            . '-'
            . gmdate('Y-m-d')
            . '.csv"'
        );

        // Prevent MIME-type guessing.
        header(
            'X-Content-Type-Options: nosniff'
        );
    }

    /**
     * Write one safely prepared CSV row.
     *
     * @param resource $handle CSV output stream.
     * @param array    $values CSV row values.
     * @return void
     */
    private static function write_csv_row(
        $handle,
        $values
    ) {

        $safe_values = array();

        foreach ($values as $value) {

            $safe_values[] = self::sanitize_csv_cell(
                $value
            );
        }

        // Use an empty escape character for standard CSV output.
        fputcsv(
            $handle,
            $safe_values,
            ',',
            '"',
            ''
        );
    }

    /**
     * Sanitize a CSV cell against spreadsheet formula injection.
     *
     * @param mixed $value Cell value.
     * @return string
     */
    private static function sanitize_csv_cell($value)
    {

        // Convert null values to empty strings.
        if (null === $value) {
            return '';
        }

        // Convert arrays and objects to JSON.
        if (is_array($value) || is_object($value)) {

            $encoded = wp_json_encode($value);

            $value = false !== $encoded
                ? $encoded
                : '';
        }

        // Convert scalar values to strings.
        if (is_scalar($value)) {
            $value = (string) $value;
        } else {
            return '';
        }

        // Remove null bytes.
        $value = str_replace(
            "\0",
            '',
            $value
        );

        /*
         * Protect spreadsheet applications from treating
         * untrusted text as a formula.
         */
        if (
            preg_match(
                '/^[\x00-\x20]*[=+\-@]/',
                $value
            )
        ) {

            $value = "'" . $value;
        }

        return $value;
    }
}