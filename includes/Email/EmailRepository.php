<?php
/**
 * MailRecord Email Repository
 *
 * Stores outgoing email activity in the database.
 *
 * @package MailRecord
 */

namespace MailRecord\Email;

if (!defined('ABSPATH')) {
    exit;
}

class EmailRepository
{
    /** Maximum recipients accepted in any address list. */
    const MAX_EMAIL_ADDRESSES = 100;

    /** Maximum encoded recipient metadata size. */
    const MAX_JSON_LENGTH = 60000;

    /** Maximum text lengths for database fields. */
    const MAX_SOURCE_LENGTH = 100;
    const MAX_FORM_ID_LENGTH = 191;
    const MAX_SENDER_LENGTH = 191;
    const MAX_SUBJECT_LENGTH = 15000;
    const MAX_ERROR_LENGTH = 15000;

    /**
     * Save a new outgoing email attempt.
     *
     * @param mixed $email Email information.
     * @return int|\WP_Error Email log ID or an error.
     */
    public function create($email)
    {
        global $wpdb;

        if (!is_array($email)) {
            return new \WP_Error('mailrecord_invalid_email', __('Invalid email information.', 'mailrecord'));
        }

        $recipients = $this->normalize_email_list(isset($email['recipients']) ? $email['recipients'] : array());
        if (empty($recipients)) {
            return new \WP_Error('mailrecord_missing_recipients', __('At least one valid recipient is required.', 'mailrecord'));
        }

        $sender = '';
        if (isset($email['sender']) && is_scalar($email['sender'])) {
            $sender = sanitize_email(trim((string) $email['sender']));
            if ('' !== $sender && (!is_email($sender) || strlen($sender) > self::MAX_SENDER_LENGTH)) {
                return new \WP_Error('mailrecord_invalid_sender', __('The sender email address is invalid.', 'mailrecord'));
            }
        }

        $source_plugin = $this->bounded_text(isset($email['source_plugin']) ? $email['source_plugin'] : '', self::MAX_SOURCE_LENGTH, true);
        $form_id = $this->bounded_text(isset($email['form_id']) ? $email['form_id'] : '', self::MAX_FORM_ID_LENGTH, false);
        $subject = $this->bounded_text(isset($email['subject']) ? $email['subject'] : '', self::MAX_SUBJECT_LENGTH, false);
        $mailer_source = $this->bounded_text(isset($email['mailer_source']) ? $email['mailer_source'] : 'wp_mail', self::MAX_SOURCE_LENGTH, true);
        if ('' === $mailer_source) {
            $mailer_source = 'wp_mail';
        }

        $cc_bcc = array('cc' => array(), 'bcc' => array());
        if (isset($email['cc_bcc']) && is_array($email['cc_bcc'])) {
            foreach (array('cc', 'bcc') as $type) {
                if (isset($email['cc_bcc'][$type])) {
                    $cc_bcc[$type] = $this->normalize_email_list($email['cc_bcc'][$type]);
                }
            }
        }

        $recipients_json = wp_json_encode($recipients);
        $cc_bcc_json = wp_json_encode($cc_bcc);
        if (false === $recipients_json || false === $cc_bcc_json || strlen($recipients_json) > self::MAX_JSON_LENGTH || strlen($cc_bcc_json) > self::MAX_JSON_LENGTH) {
            return new \WP_Error('mailrecord_email_json_failed', __('Email information could not be processed.', 'mailrecord'));
        }

        $submission_id = null;
        if (isset($email['submission_id']) && is_scalar($email['submission_id']) && '' !== (string) $email['submission_id']) {
            $raw_submission_id = (string) $email['submission_id'];
            if (!preg_match('/^[1-9][0-9]*$/', $raw_submission_id) || strlen($raw_submission_id) > 10) {
                return new \WP_Error('mailrecord_invalid_submission_id', __('The related submission ID is invalid.', 'mailrecord'));
            }
            $submission_id = (int) $raw_submission_id;
            if ($submission_id <= 0) {
                return new \WP_Error('mailrecord_invalid_submission_id', __('The related submission ID is invalid.', 'mailrecord'));
            }

            $submissions_table = $wpdb->prefix . 'mailrecord_submissions';
            $existing_submission = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$submissions_table} WHERE id = %d", $submission_id));
            if (null === $existing_submission) {
                if (!empty($wpdb->last_error)) {
                    return new \WP_Error('mailrecord_submission_lookup_failed', __('The related submission could not be verified.', 'mailrecord'));
                }
                return new \WP_Error('mailrecord_submission_not_found', __('The related submission does not exist.', 'mailrecord'));
            }
        }

        $table_name = $wpdb->prefix . 'mailrecord_email_logs';
        $current_time = current_time('mysql');
        $record = array(
            'submission_id' => $submission_id,
            'source_plugin' => $source_plugin,
            'form_id' => $form_id,
            'sender' => $sender,
            'recipients' => $recipients_json,
            'cc_bcc' => $cc_bcc_json,
            'subject' => $subject,
            'status' => 'pending',
            'error_message' => null,
            'mailer_source' => $mailer_source,
            'attempted_at' => $current_time,
            'completed_at' => null,
            'created_at' => $current_time,
        );

        $result = $wpdb->insert($table_name, $record);
        if (false === $result || (int) $wpdb->insert_id <= 0) {
            return new \WP_Error('mailrecord_email_save_failed', __('The email activity could not be saved.', 'mailrecord'));
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * Update the outcome of an email attempt.
     *
     * "succeeded" means WordPress processed the email without reporting an error;
     * it does not confirm delivery to the recipient's inbox.
     *
     * @param mixed  $email_log_id Email log ID.
     * @param mixed  $status Email outcome.
     * @param mixed  $error_message Optional error message.
     * @return bool|\WP_Error
     */
    public function update_status($email_log_id, $status, $error_message = '')
    {
        global $wpdb;

        if (!is_scalar($email_log_id) || !preg_match('/^[1-9][0-9]*$/', (string) $email_log_id) || strlen((string) $email_log_id) > 10) {
            return new \WP_Error('mailrecord_invalid_email_log_id', __('Invalid email log ID.', 'mailrecord'));
        }
        $email_log_id = (int) $email_log_id;
        if ($email_log_id <= 0) {
            return new \WP_Error('mailrecord_invalid_email_log_id', __('Invalid email log ID.', 'mailrecord'));
        }

        if (!is_scalar($status)) {
            return new \WP_Error('mailrecord_invalid_email_status', __('Invalid email status.', 'mailrecord'));
        }
        $status = sanitize_key((string) $status);
        $allowed_statuses = array('pending', 'succeeded', 'failed');
        if (!in_array($status, $allowed_statuses, true)) {
            return new \WP_Error('mailrecord_invalid_email_status', __('Invalid email status.', 'mailrecord'));
        }

        $table_name = $wpdb->prefix . 'mailrecord_email_logs';
        $existing_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table_name} WHERE id = %d", $email_log_id));
        if (null === $existing_id) {
            if (!empty($wpdb->last_error)) {
                return new \WP_Error('mailrecord_email_lookup_failed', __('The email activity could not be verified.', 'mailrecord'));
            }
            return new \WP_Error('mailrecord_email_log_not_found', __('The email activity record was not found.', 'mailrecord'));
        }

        $error_message = $this->bounded_text($error_message, self::MAX_ERROR_LENGTH, false);
        $completed_at = ('pending' !== $status) ? current_time('mysql') : null;
        $record = array(
            'status' => $status,
            'error_message' => ('' !== $error_message) ? $error_message : null,
            'completed_at' => $completed_at,
        );

        $result = $wpdb->update($table_name, $record, array('id' => $email_log_id));
        if (false === $result) {
            return new \WP_Error('mailrecord_email_update_failed', __('The email activity could not be updated.', 'mailrecord'));
        }

        return true;
    }

    /**
     * Normalize an address list, retaining only valid unique addresses.
     *
     * @param mixed $addresses Address or address list.
     * @return array
     */
    private function normalize_email_list($addresses)
    {
        if (is_string($addresses)) {
            $addresses = array($addresses);
        }
        if (!is_array($addresses)) {
            return array();
        }

        $cleaned_addresses = array();
        foreach ($addresses as $address) {
            if (!is_scalar($address)) {
                continue;
            }
            $address = sanitize_email(trim((string) $address));
            if (is_email($address) && strlen($address) <= 254) {
                $cleaned_addresses[] = $address;
            }
            if (count($cleaned_addresses) >= self::MAX_EMAIL_ADDRESSES) {
                break;
            }
        }
        return array_values(array_unique($cleaned_addresses));
    }

    /**
     * Sanitize scalar text and bound its length.
     *
     * @param mixed $value Text input.
     * @param int   $max_length Maximum length.
     * @param bool  $as_key Whether to sanitize as a key.
     * @return string
     */
    private function bounded_text($value, $max_length, $as_key)
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = (string) $value;
        $value = $as_key ? sanitize_key($value) : sanitize_text_field($value);
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max_length, 'UTF-8');
        }
        return substr($value, 0, $max_length);
    }
}