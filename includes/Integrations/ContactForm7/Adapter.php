<?php
/**
 * MailRecord Contact Form 7 Adapter
 *
 * Captures eligible Contact Form 7 submissions.
 *
 * @package MailRecord
 */

namespace MailRecord\Integrations\ContactForm7;

if (!defined('ABSPATH')) {
    exit;
}

class Adapter implements \MailRecord\Integrations\IntegrationInterface
{
    /**
     * Get the integration identifier.
     *
     * @return string
     */
    public function get_slug()
    {
        return 'contact-form-7';
    }

    /**
     * Get the integration display name.
     *
     * @return string
     */
    public function get_name()
    {
        return 'Contact Form 7';
    }

    /**
     * Check whether Contact Form 7 is available.
     *
     * @return bool
     */
    public function is_available()
    {
        return (
            defined('WPCF7_VERSION') &&
            class_exists('\\WPCF7_ContactForm') &&
            class_exists('\\WPCF7_Submission')
        );
    }

    /**
     * Register Contact Form 7 hooks.
     *
     * @return void
     */
    public function register_hooks()
    {
        add_action(
            'wpcf7_before_send_mail',
            array($this, 'capture_submission'),
            PHP_INT_MAX,
            3
        );

        add_action(
            'wpcf7_mail_sent',
            array($this, 'clear_email_context'),
            PHP_INT_MAX,
            1
        );

        add_action(
            'wpcf7_mail_failed',
            array($this, 'clear_email_context'),
            PHP_INT_MAX,
            1
        );
    }

    /**
     * Capture an eligible Contact Form 7 submission.
     *
     * @param object      $contact_form Contact Form 7 form.
     * @param bool|null   $abort        Whether email processing is aborted.
     * @param object|null $submission   Contact Form 7 submission object.
     * @return void
     */
    public function capture_submission($contact_form, &$abort = null, $submission = null)
    {
        \MailRecord\Email\EmailService::clear_submission_context();

        if (
            !is_object($contact_form) ||
            !method_exists($contact_form, 'id') ||
            !method_exists($contact_form, 'title')
        ) {
            return;
        }

        try {
            if (
                !is_object($submission) &&
                class_exists('\\WPCF7_Submission')
            ) {
                $submission = \WPCF7_Submission::get_instance();
            }

            if (
                !is_object($submission) ||
                !method_exists($submission, 'get_posted_data') ||
                !method_exists($submission, 'get_meta')
            ) {
                return;
            }

            // Respect Contact Form 7's storage restrictions.
            $do_not_store = (bool) $submission->get_meta('do_not_store');

            if (
                method_exists($contact_form, 'is_true') &&
                $contact_form->is_true('do_not_store')
            ) {
                $do_not_store = true;
            }

            if ($do_not_store) {
                return;
            }

            $form_id = absint($contact_form->id());
            if (0 === $form_id) {
                return;
            }

            $submitted_data = $submission->get_posted_data();
            if (!is_array($submitted_data)) {
                return;
            }

            // Remove internal request fields and invalid field keys.
            foreach (array_keys($submitted_data) as $field_name) {
                if (!is_string($field_name) || '' === $field_name || 0 === strpos($field_name, '_')) {
                    unset($submitted_data[$field_name]);
                }
            }

            // Exclude upload fields; MailRecord stores no file content or paths.
            if (method_exists($submission, 'uploaded_files')) {
                $uploaded_files = $submission->uploaded_files();
                if (is_array($uploaded_files)) {
                    foreach (array_keys($uploaded_files) as $field_name) {
                        if (is_string($field_name)) {
                            unset($submitted_data[$field_name]);
                        }
                    }
                }
            }

            $form_title = $contact_form->title();
            $form_name = is_string($form_title)
                ? sanitize_text_field($form_title)
                : '';

            $submission_data = array(
                'source_plugin' => 'contact-form-7',
                'form_id' => (string) $form_id,
                'form_name' => $form_name,
                'page_url' => $this->get_page_url($submission),
                'submitted_data' => $submitted_data,
                'submission_status' => 'received',
            );

            $service = new \MailRecord\Submissions\SubmissionService();
            $submission_id = $service->record($submission_data);

            if (is_wp_error($submission_id) || !is_numeric($submission_id) || (int) $submission_id < 1) {
                do_action('mailrecord_integration_error', 'contact-form-7', 'submission_record_failed');
                return;
            }

            // Do not associate mail if CF7 has already marked it as aborted.
            if (!empty($abort)) {
                return;
            }

            \MailRecord\Email\EmailService::set_submission_context(
                (int) $submission_id,
                'contact-form-7',
                (string) $form_id
            );
        } catch (\Throwable $error) {
            // Logging errors must not interrupt Contact Form 7 processing.
            do_action('mailrecord_integration_error', 'contact-form-7', 'capture_exception');
            \MailRecord\Email\EmailService::clear_submission_context();
        }
    }

    /**
     * Clear the current email submission context.
     *
     * @param mixed $contact_form Contact Form 7 form.
     * @return void
     */
    public function clear_email_context($contact_form = null)
    {
        \MailRecord\Email\EmailService::clear_submission_context();
    }

    /**
     * Retrieve a safe same-site page URL without query strings or fragments.
     *
     * @param object $submission Contact Form 7 submission.
     * @return string
     */
    private function get_page_url($submission)
    {
        if (!is_object($submission) || !method_exists($submission, 'get_meta')) {
            return '';
        }

        $url = $submission->get_meta('url');
        if (!is_string($url) || '' === $url || strlen($url) > 4096) {
            return '';
        }

        $parts = wp_parse_url($url);
        $home_parts = wp_parse_url(home_url('/'));

        if (
            !is_array($parts) ||
            !is_array($home_parts) ||
            empty($parts['host']) ||
            empty($home_parts['host'])
        ) {
            return '';
        }

        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        if (!in_array($scheme, array('http', 'https'), true)) {
            return '';
        }

        if (strtolower($parts['host']) !== strtolower($home_parts['host'])) {
            return '';
        }

        // Reject mismatched ports instead of retaining an arbitrary port.
        $incoming_port = isset($parts['port']) ? (int) $parts['port'] : null;
        $home_port = isset($home_parts['port']) ? (int) $home_parts['port'] : null;
        if ($incoming_port !== $home_port) {
            return '';
        }

        $path = isset($parts['path']) ? $parts['path'] : '/';
        if (!is_string($path) || strlen($path) > 2048) {
            return '';
        }

        $safe_url = $scheme . '://' . $home_parts['host'];
        if (null !== $home_port) {
            $safe_url .= ':' . $home_port;
        }
        $safe_url .= $path;

        return esc_url_raw($safe_url, array('http', 'https'));
    }
}