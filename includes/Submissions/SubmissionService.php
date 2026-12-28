<?php
/**
 * MailRecord Submission Service
 *
 * Coordinates the form submission recording process.
 *
 * @package MailRecord
 */

namespace MailRecord\Submissions;

if (!defined('ABSPATH')) {
    exit;
}

class SubmissionService
{
    /**
     * Submission repository.
     *
     * @var SubmissionRepository
     */
    private $repository;

    /**
     * Initialize the submission service.
     *
     * @param SubmissionRepository|null $repository Optional repository.
     */
    public function __construct(SubmissionRepository $repository = null)
    {
        if (null === $repository) {
            $repository = new SubmissionRepository();
        }

        $this->repository = $repository;
    }

    /**
     * Record a form submission.
     *
     * @param mixed $submission Submission information.
     * @return int|\WP_Error Inserted record ID or an error.
     */
    public function record($submission)
    {
        if (!is_array($submission)) {
            return new \WP_Error(
                'mailrecord_invalid_submission',
                __('The submission information must be an array.', 'mailrecord')
            );
        }

        if (!is_callable(array($this->repository, 'create'))) {
            return new \WP_Error(
                'mailrecord_submission_repository_unavailable',
                __('The submission could not be recorded.', 'mailrecord')
            );
        }

        try {
            $submission_id = $this->repository->create($submission);
        } catch (\Throwable $exception) {
            if (defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) {
                error_log('MailRecord: submission repository operation failed.');
            }

            return new \WP_Error(
                'mailrecord_submission_save_failed',
                __('The submission could not be recorded.', 'mailrecord')
            );
        }

        if (is_wp_error($submission_id)) {
            return $submission_id;
        }

        if (!is_numeric($submission_id) || (int) $submission_id < 1) {
            return new \WP_Error(
                'mailrecord_submission_save_failed',
                __('The submission could not be recorded.', 'mailrecord')
            );
        }

        // Send only the record ID through the action hook.
        try {
            do_action('mailrecord_submission_saved', (int) $submission_id);
        } catch (\Throwable $exception) {
            // A notification failure should not invalidate a saved submission.
            if (defined('WP_DEBUG') && WP_DEBUG && function_exists('error_log')) {
                error_log('MailRecord: submission notification hook failed.');
            }
        }

        return (int) $submission_id;
    }
}