<?php
/**
 * MailRecord Submission Deleter
 *
 * Deletes submission records and handles related email records.
 *
 * @package MailRecord
 */

namespace MailRecord\Submissions;

if (!defined('ABSPATH')) {
    exit;
}

class SubmissionDeleter
{

    /**
     * Delete a submission by its database ID.
     *
     * By default, related email records are preserved
     * but disconnected from the deleted submission.
     *
     * @param int  $submission_id Submission database ID.
     * @param bool $delete_related_email_logs Whether to delete related email logs.
     * @return bool|\WP_Error True on success, false if not found, or an error.
     */
    public function delete(
        $submission_id,
        $delete_related_email_logs = false
    ) {

        global $wpdb;

        // Validate the submission ID.
        $submission_id = absint($submission_id);

        if (0 === $submission_id) {
            return new \WP_Error(
                'mailrecord_invalid_submission_id',
                __('Invalid submission ID.', 'mailrecord')
            );
        }

        // Get the database table names.
        $submissions_table = $wpdb->prefix . 'mailrecord_submissions';
        $email_logs_table = $wpdb->prefix . 'mailrecord_email_logs';

        // Check whether the submission exists.
        $existing_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$submissions_table} WHERE id = %d",
                $submission_id
            )
        );

        if (null === $existing_id) {

            // Distinguish a database error from a missing record.
            if ('' !== $wpdb->last_error) {
                return new \WP_Error(
                    'mailrecord_submission_lookup_failed',
                    __('Could not check the submission record.', 'mailrecord')
                );
            }

            return false;
        }

        // Handle email records connected to this submission.
        if ($delete_related_email_logs) {

            // Delete related email records when explicitly requested.
            $email_result = $wpdb->delete(
                $email_logs_table,
                array(
                    'submission_id' => $submission_id,
                ),
                array('%d')
            );

        } else {

            // Preserve email records but remove their submission link.
            $email_result = $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$email_logs_table}
                    SET submission_id = NULL
                    WHERE submission_id = %d",
                    $submission_id
                )
            );
        }

        // Stop if handling related email records failed.
        if (false === $email_result) {
            return new \WP_Error(
                'mailrecord_related_email_update_failed',
                __('Could not update the related email records.', 'mailrecord')
            );
        }

        // Delete the submission itself.
        $delete_result = $wpdb->delete(
            $submissions_table,
            array(
                'id' => $submission_id,
            ),
            array('%d')
        );

        // Check whether deletion failed.
        if (false === $delete_result) {
            return new \WP_Error(
                'mailrecord_submission_delete_failed',
                __('Could not delete the submission.', 'mailrecord')
            );
        }

        // Confirm that a record was deleted.
        return 1 === $delete_result;
    }
}