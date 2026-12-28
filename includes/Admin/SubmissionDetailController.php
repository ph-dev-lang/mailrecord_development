<?php
/**
 * MailRecord Submission Detail Controller
 *
 * Displays an individual recorded form submission.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class SubmissionDetailController
{
    /**
     * Render an individual submission.
     *
     * @return void
     */
    public function render()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mailrecord'));
        }

        $submission_id = isset($_GET['id']) && is_scalar($_GET['id'])
            ? absint(wp_unslash($_GET['id']))
            : 0;

        if (0 === $submission_id) {
            wp_die(esc_html__('Invalid submission ID.', 'mailrecord'));
        }

        $query = new \MailRecord\Submissions\SubmissionQuery();
        $submission = $query->get_by_id($submission_id);

        if (!is_array($submission)) {
            wp_die(esc_html__('The requested submission could not be found.', 'mailrecord'));
        }

        $submitted_data = array();
        if (isset($submission['submitted_data']) && is_string($submission['submitted_data'])) {
            $decoded_data = json_decode($submission['submitted_data'], true, 32);
            if (is_array($decoded_data)) {
                $submitted_data = $decoded_data;
            }
        }

        echo '<div class="wrap mailrecord-submission-detail">';
        echo '<h1>' . esc_html__('Submission Details', 'mailrecord') . '</h1>';

        echo '<div class="mailrecord-detail-actions">';
        printf(
            '<a class="button" href="%s">%s</a>',
            esc_url(admin_url('admin.php?page=mailrecord-submissions')),
            esc_html__('Back to All Submissions', 'mailrecord')
        );

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="mailrecord-detail-delete-form">';
        echo '<input type="hidden" name="action" value="mailrecord_delete_submission">';
        echo '<input type="hidden" name="submission_id" value="' . esc_attr((string) $submission_id) . '">';
        wp_nonce_field('mailrecord_delete_submission_' . $submission_id);
        printf(
            '<button type="submit" class="button button-link-delete" onclick="return confirm(%s);">%s</button>',
            esc_attr(wp_json_encode(__('Delete this submission? This action cannot be undone.', 'mailrecord'))),
            esc_html__('Delete Submission', 'mailrecord')
        );
        echo '</form>';
        echo '</div>';

        $this->render_submission_information($submission);
        $this->render_submitted_fields($submitted_data);
        $this->render_email_history($submission_id);

        echo '</div>';
    }

    /**
     * Render submission metadata.
     *
     * @param array $submission Submission database record.
     * @return void
     */
    private function render_submission_information($submission)
    {
        $source = isset($submission['source_plugin']) && is_scalar($submission['source_plugin'])
            ? $this->get_source_name((string) $submission['source_plugin'])
            : '';
        $form_name = isset($submission['form_name']) && is_scalar($submission['form_name']) ? $submission['form_name'] : '';
        $form_id = isset($submission['form_id']) && is_scalar($submission['form_id']) ? $submission['form_id'] : '';
        $source_entry_id = isset($submission['source_entry_id']) && is_scalar($submission['source_entry_id']) ? $submission['source_entry_id'] : '';
        $status = isset($submission['submission_status']) && is_scalar($submission['submission_status']) ? sanitize_key($submission['submission_status']) : '';
        $submitted_at = isset($submission['submitted_at']) && is_string($submission['submitted_at']) ? $submission['submitted_at'] : '';
        $page_url = isset($submission['page_url']) && is_string($submission['page_url']) ? $submission['page_url'] : '';
        $safe_page_url = esc_url($page_url, array('http', 'https'));

        echo '<section class="mailrecord-detail-section">';
        echo '<h2>' . esc_html__('Submission Overview', 'mailrecord') . '</h2>';
        echo '<div class="mailrecord-detail-table-wrap">';
        echo '<table class="widefat striped mailrecord-detail-table"><tbody>';

        $this->render_information_row(__('Submission ID', 'mailrecord'), isset($submission['id']) ? $submission['id'] : '');
        $this->render_information_row(__('Form Plugin', 'mailrecord'), $source);
        $this->render_information_row(__('Form Name', 'mailrecord'), $form_name);
        $this->render_information_row(__('Form ID', 'mailrecord'), $form_id);
        $this->render_information_row(__('Source Entry ID', 'mailrecord'), $source_entry_id);
        $this->render_information_row(__('Submission Status', 'mailrecord'), ucfirst((string) $status));

        $formatted_date = '';
        if ('' !== $submitted_at) {
            $formatted_date = mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $submitted_at);
        }
        $this->render_information_row(__('Submitted At', 'mailrecord'), $formatted_date);

        echo '<tr><th scope="row">' . esc_html__('Page URL', 'mailrecord') . '</th><td>';
        if ('' !== $safe_page_url) {
            printf(
                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url($page_url),
                esc_html($page_url)
            );
        } else {
            echo '&mdash;';
        }
        echo '</td></tr>';

        echo '</tbody></table></div></section>';
    }

    /**
     * Render one metadata table row.
     *
     * @param string $label Row label.
     * @param mixed  $value Row value.
     * @return void
     */
    private function render_information_row($label, $value)
    {
        if (is_array($value) || is_object($value)) {
            $value = wp_json_encode($value);
        }

        echo '<tr>';
        printf('<th scope="row">%s</th>', esc_html($label));
        printf('<td>%s</td>', esc_html((string) $value));
        echo '</tr>';
    }

    /**
     * Render submitted form fields.
     *
     * @param array $submitted_data Decoded submission information.
     * @return void
     */
    private function render_submitted_fields($submitted_data)
    {
        echo '<section class="mailrecord-detail-section">';
        echo '<h2>' . esc_html__('Submitted Fields', 'mailrecord') . '</h2>';

        if (empty($submitted_data)) {
            echo '<div class="notice notice-info inline"><p>';
            esc_html_e('No submitted field information is available.', 'mailrecord');
            echo '</p></div></section>';
            return;
        }

        echo '<div class="mailrecord-detail-table-wrap">';
        echo '<table class="widefat striped mailrecord-detail-table">';
        echo '<thead><tr><th scope="col">' . esc_html__('Field Name', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Submitted Value', 'mailrecord') . '</th></tr></thead><tbody>';

        foreach ($submitted_data as $field_name => $field_value) {
            echo '<tr>';
            printf('<th scope="row">%s</th>', esc_html((string) $field_name));
            echo '<td class="mailrecord-field-value">';
            $this->render_field_value($field_value);
            echo '</td></tr>';
        }

        echo '</tbody></table></div></section>';
    }

    /**
     * Safely display a submitted field value.
     *
     * @param mixed $value Submitted field value.
     * @return void
     */
    private function render_field_value($value)
    {
        if (null === $value || '' === $value) {
            echo '<span class="mailrecord-empty-value">' . esc_html__('Empty', 'mailrecord') . '</span>';
            return;
        }

        if (is_array($value) || is_object($value)) {
            $encoded_value = wp_json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE, 32);
            echo '<pre class="mailrecord-nested-value">';
            echo esc_html(false !== $encoded_value ? $encoded_value : '');
            echo '</pre>';
            return;
        }

        if (is_scalar($value)) {
            echo '<div class="mailrecord-scalar-value">' . esc_html((string) $value) . '</div>';
            return;
        }

        esc_html_e('Unsupported value.', 'mailrecord');
    }

    /**
     * Render email logs linked to this submission.
     *
     * @param int $submission_id Submission ID.
     * @return void
     */
    private function render_email_history($submission_id)
    {
        $query = new \MailRecord\Email\EmailQuery();
        $email_logs = $query->get_many(array(
            'submission_id' => absint($submission_id),
            'per_page' => 20,
            'page' => 1,
            'orderby' => 'attempted_at',
            'order' => 'DESC',
        ));

        echo '<section class="mailrecord-detail-section">';
        echo '<h2>' . esc_html__('Related Email History', 'mailrecord') . '</h2>';

        if (empty($email_logs)) {
            echo '<div class="notice notice-info inline"><p>';
            esc_html_e('No email logs are linked to this submission.', 'mailrecord');
            echo '</p></div></section>';
            return;
        }

        echo '<div class="mailrecord-detail-table-wrap">';
        echo '<table class="widefat striped mailrecord-detail-table">';
        echo '<thead><tr>';
        echo '<th scope="col">' . esc_html__('Email ID', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Subject', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Sender', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Status', 'mailrecord') . '</th>';
        echo '<th scope="col">' . esc_html__('Attempted At', 'mailrecord') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($email_logs as $email) {
            $email_id = isset($email['id']) ? absint($email['id']) : 0;
            $subject = isset($email['subject']) ? $email['subject'] : '';
            $sender = isset($email['sender']) ? $email['sender'] : '';
            $status = isset($email['status']) ? sanitize_key($email['status']) : '';
            $attempted_at = isset($email['attempted_at']) ? $email['attempted_at'] : '';

            $formatted_attempt = '';
            if ($attempted_at) {
                $formatted_attempt = mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $attempted_at);
            }

            echo '<tr>';
            printf('<td>%d</td>', $email_id);
            printf('<td>%s</td>', esc_html((string) $subject));
            printf('<td>%s</td>', esc_html((string) $sender));
            printf('<td><span class="mailrecord-email-status mailrecord-email-status-%s">%s</span></td>', esc_attr($status), esc_html(ucfirst($status)));
            printf('<td>%s</td>', esc_html($formatted_attempt));
            echo '</tr>';
        }

        echo '</tbody></table></div>';
        printf(
            '<p><a class="button" href="%s">%s</a></p>',
            esc_url(admin_url('admin.php?page=mailrecord-email-logs')),
            esc_html__('View All Email Logs', 'mailrecord')
        );
        echo '</section>';
    }

    /**
     * Get the display name of a form plugin.
     *
     * @param string $source_plugin Plugin identifier.
     * @return string
     */
    private function get_source_name($source_plugin)
    {
        $sources = array(
            'contact-form-7' => 'Contact Form 7',
            'metform' => 'MetForm',
        );

        if (isset($sources[$source_plugin])) {
            return $sources[$source_plugin];
        }

        return sanitize_key($source_plugin);
    }
}