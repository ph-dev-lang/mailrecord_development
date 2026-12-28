<?php
/**
 * MailRecord Submission Data Sanitizer
 *
 * Cleans submitted form data and removes sensitive information.
 *
 * @package MailRecord
 */

namespace MailRecord\Privacy;

if (!defined('ABSPATH')) {
    exit;
}

class SubmissionDataSanitizer
{
    /** Maximum recursive nesting depth accepted. */
    const MAX_DEPTH = 20;

    /** Maximum number of entries processed per array. */
    const MAX_ARRAY_ITEMS = 500;

    /** Maximum length stored for an individual text value. */
    const MAX_TEXT_LENGTH = 100000;

    /** Maximum length stored for a field name. */
    const MAX_FIELD_NAME_LENGTH = 200;

    /** Default sensitive field names. */
    private static $sensitive_fields = array(
        'password',
        'user_password',
        'passcode',
        'secret',
        'api_key',
        'access_token',
        'refresh_token',
        'authorization',
        'credit_card',
        'card_number',
        'cvv',
        'cvc',
        'security_code',
        'ssn',
        'social_security_number',
        'bank_account_number',
        'routing_number',
    );

    /**
     * Clean submitted form data.
     *
     * @param mixed $submitted_data Submitted form data.
     * @return array
     */
    public static function sanitize_submission_data($submitted_data)
    {
        if (!is_array($submitted_data)) {
            return array();
        }

        $excluded_fields = self::get_excluded_fields();

        return self::sanitize_array($submitted_data, $excluded_fields, 0);
    }

    /** Get default and administrator-configured exclusions. */
    private static function get_excluded_fields()
    {
        $excluded_fields = self::$sensitive_fields;
        $custom_fields = get_option('mailrecord_excluded_fields', array());

        if (is_array($custom_fields)) {
            $count = 0;
            foreach ($custom_fields as $field_name) {
                if (!is_string($field_name)) {
                    continue;
                }
                if (++$count > self::MAX_ARRAY_ITEMS) {
                    break;
                }
                $field_name = self::normalize_field_name($field_name);
                if ('' !== $field_name) {
                    $excluded_fields[] = $field_name;
                }
            }
        }

        return array_values(array_unique($excluded_fields));
    }

    /** Clean an array of submitted fields. */
    private static function sanitize_array($data, $excluded_fields, $depth)
    {
        if ($depth >= self::MAX_DEPTH || !is_array($data)) {
            return array();
        }

        $cleaned_data = array();
        $processed = 0;

        foreach ($data as $key => $value) {
            if (++$processed > self::MAX_ARRAY_ITEMS) {
                break;
            }

            if (!is_int($key)) {
                if (!is_string($key)) {
                    continue;
                }
                $key = sanitize_text_field($key);
                if ('' === $key || strlen($key) > self::MAX_FIELD_NAME_LENGTH) {
                    continue;
                }
                if (self::is_sensitive_field($key, $excluded_fields)) {
                    continue;
                }
            }

            if (is_array($value) && self::is_file_upload_array($value)) {
                $cleaned_data[$key] = self::sanitize_file_metadata($value, $depth + 1);
            } elseif (is_array($value)) {
                $cleaned_data[$key] = self::sanitize_array($value, $excluded_fields, $depth + 1);
            } elseif (is_string($value)) {
                if (strlen($value) > self::MAX_TEXT_LENGTH) {
                    $value = substr($value, 0, self::MAX_TEXT_LENGTH);
                }
                $cleaned_data[$key] = sanitize_textarea_field($value);
            } elseif (is_bool($value) || is_int($value) || is_float($value) || is_null($value)) {
                $cleaned_data[$key] = $value;
            }
            // Objects and unsupported values are deliberately omitted.
        }

        return $cleaned_data;
    }

    /** Check whether a field contains sensitive information. */
    private static function is_sensitive_field($field_name, $excluded_fields)
    {
        $normalized_name = self::normalize_field_name($field_name);
        if (in_array($normalized_name, $excluded_fields, true)) {
            return true;
        }

        $pattern = '/password|passwd|passcode|secret|token|api_key|access_key|authorization|credit_card|card_number|cvv|cvc|security_code|social_security|ssn|bank_account|routing_number/i';
        return (bool) preg_match($pattern, $normalized_name);
    }

    /** Normalize a field name for comparison. */
    private static function normalize_field_name($field_name)
    {
        $field_name = strtolower((string) $field_name);
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $field_name);
        if (!is_string($normalized)) {
            return '';
        }
        return trim($normalized, '_');
    }

    /** Identify a standard PHP uploaded-file array. */
    private static function is_file_upload_array($value)
    {
        return array_key_exists('name', $value)
            && array_key_exists('size', $value)
            && array_key_exists('error', $value);
    }

    /** Store safe file metadata without storing file paths or file contents. */
    private static function sanitize_file_metadata($file_data, $depth)
    {
        if ($depth >= self::MAX_DEPTH) {
            return array('is_uploaded_file' => true, 'metadata_omitted' => true);
        }

        $metadata = array('is_uploaded_file' => true);
        if (isset($file_data['name'])) {
            $metadata['name'] = self::sanitize_uploaded_name($file_data['name'], $depth + 1);
        }
        if (isset($file_data['type'])) {
            $metadata['type'] = self::sanitize_file_value($file_data['type'], 'type', $depth + 1);
        }
        if (isset($file_data['size'])) {
            $metadata['size'] = self::sanitize_file_value($file_data['size'], 'size', $depth + 1);
        }
        if (isset($file_data['error'])) {
            $metadata['error'] = self::sanitize_file_value($file_data['error'], 'error', $depth + 1);
        }
        // Never retain tmp_name, file contents, or other server-side path values.
        return $metadata;
    }

    /** Clean uploaded-file metadata values, including multi-file arrays. */
    private static function sanitize_file_value($value, $type, $depth)
    {
        if ($depth >= self::MAX_DEPTH) {
            return null;
        }
        if (is_array($value)) {
            $cleaned = array();
            $processed = 0;
            foreach ($value as $key => $item) {
                if (++$processed > self::MAX_ARRAY_ITEMS) {
                    break;
                }
                $safe_key = is_int($key) ? $key : sanitize_text_field((string) $key);
                $cleaned[$safe_key] = self::sanitize_file_value($item, $type, $depth + 1);
            }
            return $cleaned;
        }
        if (!is_scalar($value)) {
            return null;
        }
        if ('size' === $type || 'error' === $type) {
            return max(0, (int) $value);
        }
        $value = (string) $value;
        if (strlen($value) > self::MAX_TEXT_LENGTH) {
            $value = substr($value, 0, self::MAX_TEXT_LENGTH);
        }
        return sanitize_text_field($value);
    }

    /** Sanitize an uploaded filename, including multiple filenames. */
    private static function sanitize_uploaded_name($value, $depth)
    {
        if ($depth >= self::MAX_DEPTH) {
            return null;
        }
        if (is_array($value)) {
            $names = array();
            $processed = 0;
            foreach ($value as $key => $name) {
                if (++$processed > self::MAX_ARRAY_ITEMS) {
                    break;
                }
                $safe_key = is_int($key) ? $key : sanitize_text_field((string) $key);
                $names[$safe_key] = self::sanitize_uploaded_name($name, $depth + 1);
            }
            return $names;
        }
        if (!is_string($value)) {
            return '';
        }
        $filename = basename(str_replace('\\', '/', $value));
        if (strlen($filename) > self::MAX_TEXT_LENGTH) {
            $filename = substr($filename, 0, self::MAX_TEXT_LENGTH);
        }
        return sanitize_file_name($filename);
    }
}