<?php
/**
 * MailRecord Email Deleter
 *
 * Deletes individual or multiple email activity records.
 *
 * @package MailRecord
 */

namespace MailRecord\Email;

if (!defined('ABSPATH')) {
    exit;
}

class EmailDeleter
{
    /** Maximum number of records accepted in one bulk delete request. */
    const MAX_BULK_IDS = 500;

    /**
     * Delete one email activity record.
     *
     * @param int|string $email_log_id Email log database ID.
     * @return bool|\WP_Error True if deleted, false if not found, or an error.
     */
    public function delete($email_log_id)
    {
        global $wpdb;

        $email_log_id = $this->validate_id($email_log_id);
        if (is_wp_error($email_log_id)) {
            return $email_log_id;
        }

        $table_name = $wpdb->prefix . 'mailrecord_email_logs';

        $result = $wpdb->delete(
            $table_name,
            array('id' => $email_log_id),
            array('%d')
        );

        if (false === $result) {
            return new \WP_Error(
                'mailrecord_email_delete_failed',
                __('The email activity could not be deleted.', 'mailrecord')
            );
        }

        if (0 === $result) {
            return false;
        }

        do_action('mailrecord_email_log_deleted', $email_log_id);

        return true;
    }

    /**
     * Delete multiple email activity records.
     *
     * @param array $email_log_ids Email log database IDs.
     * @return int|\WP_Error Number of deleted records or an error.
     */
    public function delete_many($email_log_ids)
    {
        global $wpdb;

        if (!is_array($email_log_ids)) {
            return new \WP_Error(
                'mailrecord_invalid_email_log_ids',
                __('Email log IDs must be provided as an array.', 'mailrecord')
            );
        }

        if (count($email_log_ids) > self::MAX_BULK_IDS) {
            return new \WP_Error(
                'mailrecord_too_many_email_log_ids',
                __('Too many email activity IDs were provided. Please delete fewer records at a time.', 'mailrecord')
            );
        }

        $validated_ids = array();
        foreach ($email_log_ids as $raw_id) {
            $id = $this->validate_id($raw_id);
            if (is_wp_error($id)) {
                return new \WP_Error(
                    'mailrecord_invalid_email_log_ids',
                    __('One or more email activity IDs are invalid.', 'mailrecord')
                );
            }
            $validated_ids[] = $id;
        }

        $email_log_ids = array_values(array_unique($validated_ids));

        if (empty($email_log_ids)) {
            return new \WP_Error(
                'mailrecord_empty_email_log_ids',
                __('No valid email log IDs were provided.', 'mailrecord')
            );
        }

        $table_name = $wpdb->prefix . 'mailrecord_email_logs';
        $placeholders = implode(', ', array_fill(0, count($email_log_ids), '%d'));
        $sql = "DELETE FROM {$table_name} WHERE id IN ({$placeholders})";
        $prepared_sql = $wpdb->prepare($sql, $email_log_ids);

        if (empty($prepared_sql)) {
            return new \WP_Error(
                'mailrecord_email_bulk_delete_failed',
                __('The selected email activities could not be deleted.', 'mailrecord')
            );
        }

        $result = $wpdb->query($prepared_sql);
        if (false === $result) {
            return new \WP_Error(
                'mailrecord_email_bulk_delete_failed',
                __('The selected email activities could not be deleted.', 'mailrecord')
            );
        }

        $deleted_count = (int) $result;
        if ($deleted_count > 0) {
            do_action('mailrecord_email_logs_deleted', $email_log_ids, $deleted_count);
        }

        return $deleted_count;
    }

    /**
     * Validate a database ID without silently converting malformed values.
     *
     * @param mixed $raw_id Raw ID value.
     * @return int|\WP_Error Positive integer ID or error.
     */
    private function validate_id($raw_id)
    {
        if (!is_int($raw_id) && !is_string($raw_id)) {
            return new \WP_Error(
                'mailrecord_invalid_email_log_id',
                __('Invalid email log ID.', 'mailrecord')
            );
        }

        if (is_string($raw_id) && !preg_match('/^[1-9][0-9]*$/', $raw_id)) {
            return new \WP_Error(
                'mailrecord_invalid_email_log_id',
                __('Invalid email log ID.', 'mailrecord')
            );
        }

        if (is_int($raw_id) && $raw_id <= 0) {
            return new \WP_Error(
                'mailrecord_invalid_email_log_id',
                __('Invalid email log ID.', 'mailrecord')
            );
        }

        $id = (int) $raw_id;
        if ($id <= 0 || (string) $id !== (string) $raw_id) {
            return new \WP_Error(
                'mailrecord_invalid_email_log_id',
                __('Invalid email log ID.', 'mailrecord')
            );
        }

        return $id;
    }
}