<?php
/**
 * MailRecord MetForm Adapter
 *
 * Captures saved MetForm submissions.
 *
 * @package MailRecord
 */

namespace MailRecord\Integrations\MetForm;

if (!defined('ABSPATH')) {
    exit;
}

class Adapter implements \MailRecord\Integrations\IntegrationInterface
{
    /** Maximum number of fields processed at each array level. */
    const MAX_FIELDS = 500;

    /** Maximum recursive nesting depth. */
    const MAX_DEPTH = 20;

    /** Maximum field-key length. */
    const MAX_KEY_LENGTH = 100;

    /** Maximum identifier length. */
    const MAX_IDENTIFIER_LENGTH = 191;

    /**
     * Get the integration identifier.
     *
     * @return string
     */
    public function get_slug()
    {
        return 'metform';
    }

    /**
     * Get the integration display name.
     *
     * @return string
     */
    public function get_name()
    {
        return 'MetForm';
    }

    /**
     * Check whether MetForm is available.
     *
     * @return bool
     */
    public function is_available()
    {
        return did_action('metform/after_load') > 0;
    }

    /**
     * Register MetForm submission hooks.
     *
     * @return void
     */
    public function register_hooks()
    {
        add_action(
            'metform/entries/after_insert',
            array($this, 'capture_submission'),
            10,
            4
        );
    }

    /**
     * Capture a saved MetForm submission.
     *
     * @param mixed $entry_id Entry database ID.
     * @param mixed $form_id Form identifier.
     * @param mixed $form_data Submitted form fields.
     * @param mixed $form_settings Form settings.
     * @return void
     */
    public function capture_submission($entry_id, $form_id, $form_data, $form_settings)
    {
        $entry_id = $this->validate_identifier($entry_id);
        $form_id = $this->validate_identifier($form_id);

        if ('' === $entry_id || '' === $form_id || !is_array($form_data)) {
            return;
        }

        // Limit the top-level input before recursively filtering it.
        if (count($form_data) > self::MAX_FIELDS) {
            $form_data = array_slice($form_data, 0, self::MAX_FIELDS, true);
        }

        $submitted_data = $this->filter_submission_data($form_data, 0);
        $form_name = $this->get_form_name($form_id);

        $submission = array(
            'source_plugin' => 'metform',
            'form_id' => $form_id,
            'form_name' => $form_name,
            'source_entry_id' => $entry_id,
            'submitted_data' => $submitted_data,
            'submission_status' => 'received',
        );

        try {
            $service = new \MailRecord\Submissions\SubmissionService();
            $result = $service->record($submission);
        } catch (\Throwable $exception) {
            do_action('mailrecord_integration_error', 'metform', new \WP_Error(
                'mailrecord_metform_capture_error',
                __('MailRecord could not record a MetForm submission.', 'mailrecord')
            ));
            return;
        }

        if (is_wp_error($result)) {
            do_action('mailrecord_integration_error', 'metform', $result);
            return;
        }

        do_action('mailrecord_metform_submission_saved', $result, $entry_id, $form_id);
    }

    /**
     * Filter submitted values, excluding internal, sensitive, and upload fields.
     *
     * @param array $data Submitted data.
     * @param int   $depth Current nesting depth.
     * @return array
     */
    private function filter_submission_data($data, $depth)
    {
        if (!is_array($data) || $depth >= self::MAX_DEPTH) {
            return array();
        }

        $cleaned_data = array();
        $processed = 0;

        foreach ($data as $key => $value) {
            if (++$processed > self::MAX_FIELDS) {
                break;
            }

            if (!is_string($key) && !is_int($key)) {
                continue;
            }

            $key = (string) $key;
            if ('' === $key || strlen($key) > self::MAX_KEY_LENGTH) {
                continue;
            }

            // Skip internal fields, likely file fields, and sensitive fields.
            if (
                '_' === substr($key, 0, 1) ||
                preg_match('/file|upload|attachment/i', $key) ||
                preg_match('/pass(word)?|secret|token|api[_-]?key|credit[_-]?card|card[_-]?number|cvv|cvc|security[_-]?code/i', $key)
            ) {
                continue;
            }

            if (is_array($value)) {
                $cleaned_data[$key] = $this->filter_submission_data($value, $depth + 1);
            } elseif (
                is_string($value) ||
                is_int($value) ||
                is_float($value) ||
                is_bool($value) ||
                is_null($value)
            ) {
                $cleaned_data[$key] = $value;
            }
            // Objects and resources are intentionally not stored.
        }

        return $cleaned_data;
    }

    /**
     * Validate and sanitize a scalar identifier.
     *
     * @param mixed $value Identifier.
     * @return string
     */
    private function validate_identifier($value)
    {
        if (!is_scalar($value)) {
            return '';
        }

        $value = sanitize_text_field((string) $value);
        if ('' === $value || strlen($value) > self::MAX_IDENTIFIER_LENGTH) {
            return '';
        }

        return $value;
    }

    /**
     * Retrieve the MetForm form name.
     *
     * @param string $form_id Form identifier.
     * @return string
     */
    private function get_form_name($form_id)
    {
        $post_id = absint($form_id);
        if ($post_id > 0) {
            $title = get_the_title($post_id);
            if (is_string($title) && '' !== $title) {
                return sanitize_text_field($title);
            }
        }

        return __('MetForm Form', 'mailrecord');
    }
}