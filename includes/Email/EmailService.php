<?php
/**
 * MailRecord Email Service
 *
 * Connects the email repository to WordPress email hooks.
 *
 * @package MailRecord
 */

namespace MailRecord\Email;

if (!defined('ABSPATH')) {
    exit;
}

class EmailService
{

    /**
     * Prevent duplicate hook registration.
     *
     * @var bool
     */
    private static $registered = false;

    /**
     * Repository instance.
     *
     * @var EmailRepository
     */
    private $repository;

    /**
     * Pending email log IDs for this request.
     *
     * The most recently created attempt is processed first.
     *
     * @var array
     */
    private static $pending_email_ids = array();

    /**
     * Optional form submission context.
     *
     * @var array
     */
    private static $submission_context = array();

    /** Maximum number of outstanding email attempts tracked in one request.
     *
     * @var int
     */
    const MAX_PENDING_EMAILS = 500;

    /** Maximum header input size accepted for metadata parsing.
     *
     * @var int
     */
    const MAX_HEADER_BYTES = 20000;

    /** Maximum number of header lines parsed.
     *
     * @var int
     */
    const MAX_HEADER_LINES = 100;

    /** Maximum number of email addresses extracted from one field.
     *
     * @var int
     */
    const MAX_EMAIL_ADDRESSES = 100;
    const MAX_FIELD_ITEMS = 100;
    const MAX_FIELD_BYTES = 4096;

    /**
     * Initialize the email service.
     *
     * @param EmailRepository|null $repository Optional repository.
     */
    public function __construct(EmailRepository $repository = null)
    {

        if (null === $repository) {
            $repository = new EmailRepository();
        }

        $this->repository = $repository;
    }

    /**
     * Register WordPress email hooks.
     *
     * @return void
     */
    public static function register()
    {

        if (self::$registered) {
            return;
        }

        $service = new self();

        // Capture outgoing emails through the standard wp_mail() path.
        add_filter(
            'wp_mail',
            array($service, 'capture_email_attempt'),
            PHP_INT_MAX,
            1
        );

        // Handle emails processed by another mail provider.
        add_filter(
            'pre_wp_mail',
            array($service, 'handle_preempted_email'),
            PHP_INT_MAX,
            2
        );

        // Update records after WordPress reports success.
        add_action(
            'wp_mail_succeeded',
            array($service, 'handle_email_succeeded'),
            10,
            1
        );

        // Update records after WordPress reports failure.
        add_action(
            'wp_mail_failed',
            array($service, 'handle_email_failed'),
            10,
            1
        );

        self::$registered = true;
    }

    /**
     * Set the context of a form submission.
     *
     * Integrations can call this before triggering an email.
     *
     * @param int    $submission_id Related submission ID.
     * @param string $source_plugin Source plugin identifier.
     * @param string $form_id Form identifier.
     * @return void
     */
    public static function set_submission_context(
        $submission_id = 0,
        $source_plugin = '',
        $form_id = ''
    ) {

        self::$submission_context = array();

        $submission_id = absint($submission_id);

        if ($submission_id > 0) {
            self::$submission_context['submission_id'] = $submission_id;
        }

        if (is_scalar($source_plugin)) {
            $source_plugin = substr(
                sanitize_key((string) $source_plugin),
                0,
                100
            );

            if ('' !== $source_plugin) {
                self::$submission_context['source_plugin'] = $source_plugin;
            }
        }

        if (is_scalar($form_id)) {
            $form_id = substr(
                sanitize_text_field((string) $form_id),
                0,
                191
            );

            if ('' !== $form_id) {
                self::$submission_context['form_id'] = $form_id;
            }
        }
    }

    /**
     * Clear the current form submission context.
     *
     * @return void
     */
    public static function clear_submission_context()
    {

        self::$submission_context = array();
    }

    /**
     * Capture an outgoing email attempt.
     *
     * @param mixed $args WordPress email arguments.
     * @return mixed Original email arguments.
     */
    public function capture_email_attempt($args)
    {

        // Do not interfere with invalid email arguments.
        if (!is_array($args)) {
            return $args;
        }

        // Extract recipient addresses.
        $recipients = $this->extract_email_addresses(
            isset($args['to'])
            ? $args['to']
            : array()
        );

        // Extract sender, CC and BCC information.
        $header_data = $this->parse_headers(
            isset($args['headers'])
            ? $args['headers']
            : array()
        );

        // Get the subject.
        $subject = '';

        if (
            isset($args['subject']) &&
            is_scalar($args['subject'])
        ) {
            $subject = substr(
                sanitize_text_field((string) $args['subject']),
                0,
                255
            );
        }

        // Prepare the email record.
        $email_data = array_merge(
            self::$submission_context,
            array(
                'sender' => $header_data['sender'],
                'recipients' => $recipients,
                'cc_bcc' => array(
                    'cc' => $header_data['cc'],
                    'bcc' => $header_data['bcc'],
                ),
                'subject' => $subject,
                'mailer_source' => 'wp_mail',
            )
        );

        // Save the pending email record.
        // The message body and attachments are deliberately excluded.
        try {
            $email_log_id = $this->repository->create($email_data);
        } catch (\Throwable $exception) {
            $this->report_logging_failure();
            return $args;
        }

        // Do not interfere with email sending if logging fails.
        if (is_wp_error($email_log_id)) {

            $this->report_repository_error($email_log_id);

            return $args;
        }

        // Keep the ID until WordPress reports the email outcome.
        self::$pending_email_ids[] = (int) $email_log_id;

        // Prevent an unexpectedly large request from accumulating an
        // unbounded tracking stack. If an overflow occurs, discard only
        // the oldest tracking pointer; its log remains pending to indicate
        // that MailRecord could not determine the outcome.
        if (count(self::$pending_email_ids) > self::MAX_PENDING_EMAILS) {
            array_shift(self::$pending_email_ids);
        }

        // Return the original email arguments unchanged.
        return $args;
    }

    /**
     * Handle an email intercepted by the pre_wp_mail filter.
     *
     * @param mixed $return Existing short-circuit result.
     * @param array $args Email arguments.
     * @return mixed Original short-circuit result.
     */
    public function handle_preempted_email($return, $args)
    {

        // A null value means WordPress should continue normally.
        if (null === $return) {
            return $return;
        }

        $email_log_id = $this->get_next_pending_email_id();

        if (0 === $email_log_id) {
            return $return;
        }

        // Another provider handled or rejected the email.
        if ((bool) $return) {

            $result = $this->safe_update_status($email_log_id, 'succeeded');

        } else {

            $result = $this->safe_update_status(
                $email_log_id,
                'failed',
                __('The email provider reported that the email was not sent.', 'mailrecord')
            );
        }

        $this->report_repository_error($result);

        // Never change the result returned by another provider.
        return $return;
    }

    /**
     * Handle a successful WordPress email attempt.
     *
     * @param array $mail_data WordPress email data.
     * @return void
     */
    public function handle_email_succeeded($mail_data)
    {

        $email_log_id = $this->get_next_pending_email_id();

        if (0 === $email_log_id) {
            return;
        }

        // Do not store or process the message body from $mail_data.
        $result = $this->safe_update_status($email_log_id, 'succeeded');

        $this->report_repository_error($result);
    }

    /**
     * Handle a failed WordPress email attempt.
     *
     * @param \WP_Error $error WordPress email error.
     * @return void
     */
    public function handle_email_failed($error)
    {

        $email_log_id = $this->get_next_pending_email_id();

        if (0 === $email_log_id) {
            return;
        }

        // Avoid storing provider diagnostics because they may contain personal data.
        $error_message = __('WordPress reported that the email could not be sent.', 'mailrecord');

        $result = $this->safe_update_status(
            $email_log_id,
            'failed',
            $error_message
        );

        $this->report_repository_error($result);
    }

    /**
     * Get and remove the most recent pending email log ID.
     *
     * @return int
     */
    private function get_next_pending_email_id()
    {

        if (empty(self::$pending_email_ids)) {
            return 0;
        }

        return (int) array_pop(
            self::$pending_email_ids
        );
    }

    /**
     * Extract email addresses from strings or arrays.
     *
     * Supports addresses written as:
     * - customer@example.com
     * - Customer Name <customer@example.com>
     *
     * @param mixed $value Email addresses.
     * @return array
     */
    private function extract_email_addresses($value)
    {

        if (!is_array($value)) {
            $value = array($value);
        }

        $addresses = array();

        $items_examined = 0;

        foreach ($value as $item) {

            if (count($addresses) >= self::MAX_EMAIL_ADDRESSES || $items_examined >= self::MAX_FIELD_ITEMS) {
                break;
            }

            if (!is_scalar($item)) {
                continue;
            }

            $items_examined++;
            $item = substr((string) $item, 0, self::MAX_FIELD_BYTES);

            // Extract standard email addresses.
            preg_match_all(
                '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
                $item,
                $matches
            );

            foreach ($matches[0] as $match) {

                if (count($addresses) >= self::MAX_EMAIL_ADDRESSES) {
                    break 2;
                }

                $address = sanitize_email($match);

                if (is_email($address)) {
                    $addresses[] = $address;
                }
            }
        }

        return array_values(
            array_unique($addresses)
        );
    }

    /**
     * Parse email headers.
     *
     * @param mixed $headers Email headers.
     * @return array
     */
    private function parse_headers($headers)
    {

        $result = array(
            'sender' => '',
            'cc' => array(),
            'bcc' => array(),
        );

        $lines = array();

        if (is_string($headers)) {

            // Parse only a bounded amount of header metadata.
            $headers = substr($headers, 0, self::MAX_HEADER_BYTES);

            $lines = preg_split(
                '/\r\n|\r|\n/',
                $headers,
                self::MAX_HEADER_LINES + 1
            );

            if (is_array($lines)) {
                $lines = array_slice($lines, 0, self::MAX_HEADER_LINES);
            }

        } elseif (is_array($headers)) {

            foreach ($headers as $key => $value) {

                if (count($lines) >= self::MAX_HEADER_LINES) {
                    break;
                }

                if (!is_scalar($value)) {
                    continue;
                }

                // Support both ordinary header lines and keyed headers.
                if (
                    is_string($key) &&
                    !is_numeric($key)
                ) {

                    $lines[] = substr($key . ': ' . (string) $value, 0, self::MAX_FIELD_BYTES);

                } else {

                    $lines[] = substr((string) $value, 0, self::MAX_FIELD_BYTES);
                }
            }
        }

        foreach ($lines as $line) {

            if (!is_string($line) || strlen($line) > self::MAX_HEADER_BYTES) {
                continue;
            }

            $separator = strpos($line, ':');

            if (false === $separator) {
                continue;
            }

            $name = strtolower(
                trim(substr($line, 0, $separator))
            );

            $value = trim(
                substr($line, $separator + 1)
            );

            if ('from' === $name) {

                $sender_addresses = $this->extract_email_addresses(
                    $value
                );

                if (!empty($sender_addresses)) {
                    $result['sender'] = $sender_addresses[0];
                }
            }

            if ('cc' === $name) {

                $result['cc'] = array_merge(
                    $result['cc'],
                    $this->extract_email_addresses($value)
                );
            }

            if ('bcc' === $name) {

                $result['bcc'] = array_merge(
                    $result['bcc'],
                    $this->extract_email_addresses($value)
                );
            }
        }

        // Remove duplicate addresses.
        $result['cc'] = array_values(
            array_unique($result['cc'])
        );

        $result['bcc'] = array_values(
            array_unique($result['bcc'])
        );

        return $result;
    }

    /**
     * Report an error from the email repository.
     *
     * @param mixed $result Repository result.
     * @return void
     */
    private function safe_update_status($email_log_id, $status, $error_message = '')
    {
        try {
            return $this->repository->update_status($email_log_id, $status, $error_message);
        } catch (\Throwable $exception) {
            $this->report_logging_failure();
            return false;
        }
    }

    /** Report repository errors without interrupting email processing. */
    private function report_repository_error($result)
    {
        if (!is_wp_error($result) || !function_exists('do_action')) {
            return;
        }

        try {
            do_action('mailrecord_email_log_error', $result);
        } catch (\Throwable $exception) {
            // A diagnostic listener must never disrupt email processing.
        }
    }

    /** Report an unexpected logging failure with no sensitive details. */
    private function report_logging_failure()
    {
        if (!function_exists('do_action')) {
            return;
        }

        try {
            do_action(
                'mailrecord_email_log_error',
                new \WP_Error(
                    'mailrecord_email_logging_exception',
                    __('MailRecord could not record the email activity.', 'mailrecord')
                )
            );
        } catch (\Throwable $exception) {
            // Diagnostics are deliberately non-blocking.
        }
    }

}