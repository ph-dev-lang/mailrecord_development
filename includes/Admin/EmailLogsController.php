<?php
/**
 * MailRecord Email Logs Controller
 *
 * Displays, searches, filters and manages outgoing email records.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class EmailLogsController
{

    /**
     * Admin page slug.
     */
    const PAGE_SLUG = 'mailrecord-email-logs';

    /**
     * Number of records per page.
     */
    const PER_PAGE = 20;

    /**
     * Render the Email Logs administration page.
     *
     * @return void
     */
    public function render()
    {

        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__(
                    'You do not have permission to access this page.',
                    'mailrecord'
                )
            );
        }

        $filters = $this->get_filters();

        $query = new \MailRecord\Email\EmailQuery();

        $total_emails = $query->count($filters);

        $total_pages = (int) ceil(
            $total_emails / self::PER_PAGE
        );

        // Clamp the page to the available range, including after deletions.
        if ($total_pages > 0 && $filters['page'] > $total_pages) {
            $filters['page'] = $total_pages;
        } else if (0 === $total_pages) {
            $filters['page'] = 1;
        }

        $emails = $query->get_many(
            array_merge(
                $filters,
                array(
                    'per_page' => self::PER_PAGE,
                    'page' => $filters['page'],
                    'orderby' => 'attempted_at',
                    'order' => 'DESC',
                )
            )
        );

        echo '<div class="wrap mailrecord-email-logs">';

        echo '<h1>' . esc_html__(
            'Email Logs',
            'mailrecord'
        ) . '</h1>';

        printf(
            '<p>%s %s</p>',
            esc_html__(
                'Total recorded email attempts:',
                'mailrecord'
            ),
            esc_html(
                number_format_i18n($total_emails)
            )
        );

        $this->render_export_button();

        $this->render_filters($filters);

        $this->render_table($emails);

        if ($total_pages > 1) {
            $this->render_pagination(
                $filters,
                $total_pages
            );
        }

        echo '</div>';
    }

    /**
     * Render the CSV export button.
     *
     * @return void
     */
    private function render_export_button()
    {

        $export_url = wp_nonce_url(
            admin_url(
                'admin-post.php?action=mailrecord_export_email_logs'
            ),
            'mailrecord_export_email_logs'
        );

        echo '<p>';

        printf(
            '<a class="button button-primary" href="%s">%s</a>',
            esc_url($export_url),
            esc_html__(
                'Export All Email Logs (CSV)',
                'mailrecord'
            )
        );

        echo '</p>';
    }

    /**
     * Retrieve and sanitize email filters.
     *
     * @return array
     */
    private function get_filters()
    {

        $search = '';

        if (
            isset($_GET['mailrecord_email_search']) &&
            is_string($_GET['mailrecord_email_search'])
        ) {
            $search = sanitize_text_field(
                wp_unslash($_GET['mailrecord_email_search'])
            );

            // Keep search input reasonably bounded.
            if (function_exists('mb_substr')) {
                $search = mb_substr($search, 0, 200);
            } else {
                $search = substr($search, 0, 200);
            }
        }

        $status = '';

        if (
            isset($_GET['mailrecord_email_status']) &&
            is_string($_GET['mailrecord_email_status'])
        ) {
            $status = sanitize_key(
                wp_unslash($_GET['mailrecord_email_status'])
            );
        }

        $allowed_statuses = array(
            'pending',
            'succeeded',
            'failed',
        );

        if (
            !in_array(
                $status,
                $allowed_statuses,
                true
            )
        ) {
            $status = '';
        }

        $date_from = $this->get_date_filter(
            'mailrecord_email_date_from'
        );

        $date_to = $this->get_date_filter(
            'mailrecord_email_date_to'
        );

        // Reject reversed date ranges to avoid confusing results.
        if (
            '' !== $date_from &&
            '' !== $date_to &&
            $date_from > $date_to
        ) {
            $date_from = '';
            $date_to = '';
        }

        $page = 1;

        if (isset($_GET['paged']) && is_scalar($_GET['paged'])) {
            $requested_page = absint(wp_unslash($_GET['paged']));
            $page = max(1, min($requested_page, 100000));
        }

        return array(
            'search' => $search,
            'status' => $status,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'page' => $page,
        );
    }

    /**
     * Validate a date filter.
     *
     * @param string $key GET parameter name.
     * @return string
     */
    private function get_date_filter($key)
    {

        if (
            !isset($_GET[$key]) ||
            !is_string($_GET[$key])
        ) {
            return '';
        }

        $date = sanitize_text_field(
            wp_unslash($_GET[$key])
        );

        if (
            !preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $date
            )
        ) {
            return '';
        }

        $parts = explode('-', $date);

        if (
            !checkdate(
                (int) $parts[1],
                (int) $parts[2],
                (int) $parts[0]
            )
        ) {
            return '';
        }

        return $date;
    }

    /**
     * Render email search and filter controls.
     *
     * @param array $filters Current filters.
     * @return void
     */
    private function render_filters($filters)
    {

        echo '<form method="get" action="'
            . esc_url(admin_url('admin.php'))
            . '" style="margin:20px 0;">';

        echo '<input type="hidden" name="page" value="'
            . esc_attr(self::PAGE_SLUG)
            . '">';

        echo '<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">';

        printf(
            '<input type="search" name="mailrecord_email_search" value="%s" placeholder="%s" class="regular-text">',
            esc_attr($filters['search']),
            esc_attr__(
                'Search sender, recipient or subject...',
                'mailrecord'
            )
        );

        echo '<select name="mailrecord_email_status">';

        echo '<option value="">';
        esc_html_e('All Email Statuses', 'mailrecord');
        echo '</option>';

        $statuses = array(
            'pending' => __('Pending', 'mailrecord'),
            'succeeded' => __('Succeeded', 'mailrecord'),
            'failed' => __('Failed', 'mailrecord'),
        );

        foreach ($statuses as $status => $label) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($status),
                selected(
                    $filters['status'],
                    $status,
                    false
                ),
                esc_html($label)
            );
        }

        echo '</select>';

        printf(
            '<input type="date" name="mailrecord_email_date_from" value="%s" aria-label="%s">',
            esc_attr($filters['date_from']),
            esc_attr__('Start date', 'mailrecord')
        );

        printf(
            '<input type="date" name="mailrecord_email_date_to" value="%s" aria-label="%s">',
            esc_attr($filters['date_to']),
            esc_attr__('End date', 'mailrecord')
        );

        submit_button(
            __('Filter', 'mailrecord'),
            'secondary',
            'submit',
            false
        );

        echo ' <a class="button" href="'
            . esc_url(
                admin_url(
                    'admin.php?page=' . self::PAGE_SLUG
                )
            )
            . '">';

        esc_html_e('Reset', 'mailrecord');

        echo '</a>';

        echo '</div>';

        echo '</form>';
    }

    /**
     * Render the email logs table.
     *
     * @param array $emails Email records.
     * @return void
     */
    private function render_table($emails)
    {

        echo '<table class="wp-list-table widefat fixed striped">';

        echo '<thead><tr>';

        $columns = array(
            __('ID', 'mailrecord'),
            __('Sender', 'mailrecord'),
            __('Recipients', 'mailrecord'),
            __('Subject', 'mailrecord'),
            __('Status', 'mailrecord'),
            __('Attempted At', 'mailrecord'),
            __('Actions', 'mailrecord'),
        );

        foreach ($columns as $column) {
            printf(
                '<th scope="col">%s</th>',
                esc_html($column)
            );
        }

        echo '</tr></thead>';

        echo '<tbody>';

        if (empty($emails)) {

            echo '<tr><td colspan="8">';

            esc_html_e(
                'No email records found.',
                'mailrecord'
            );

            echo '</td></tr>';

        } else {

            foreach ($emails as $email) {
                $this->render_email_row($email);
            }
        }

        echo '</tbody>';

        echo '</table>';
    }

    /**
     * Render one email activity row.
     *
     * @param array $email Email database record.
     * @return void
     */
    private function render_email_row($email)
    {

        $id = isset($email['id'])
            ? absint($email['id'])
            : 0;

        $sender = isset($email['sender'])
            ? $email['sender']
            : '';

        $subject = isset($email['subject'])
            ? $email['subject']
            : '';

        $status = isset($email['status'])
            ? $email['status']
            : '';

        $attempted_at = isset($email['attempted_at'])
            ? $email['attempted_at']
            : '';

        $recipients = array();

        if (
            isset($email['recipients']) &&
            is_string($email['recipients'])
        ) {
            $decoded = json_decode(
                $email['recipients'],
                true
            );

            if (is_array($decoded)) {
                $recipients = $decoded;
            }
        }

        $formatted_date = '';

        if ('' !== $attempted_at) {
            $formatted_date = mysql2date(
                get_option('date_format') . ' '
                . get_option('time_format'),
                $attempted_at
            );
        }

        echo '<tr>';

        printf(
            '<td>%s</td>',
            esc_html($id)
        );

        printf(
            '<td>%s</td>',
            esc_html($sender)
        );

        echo '<td>';

        $this->render_recipient_summary(
            $recipients
        );

        echo '</td>';

        printf(
            '<td>%s</td>',
            esc_html(
                '' !== $subject
                ? $subject
                : __('(No subject)', 'mailrecord')
            )
        );

        printf(
            '<td>%s</td>',
            esc_html(ucfirst($status))
        );

        printf(
            '<td>%s</td>',
            esc_html($formatted_date)
        );

        // Delete action.
        echo '<td>';

        $this->render_delete_form($id);

        echo '</td>';

        echo '</tr>';
    }

    /**
     * Render a secure delete form for one email log.
     *
     * @param int $email_log_id Email log ID.
     * @return void
     */
    private function render_delete_form($email_log_id)
    {

        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<form method="post" action="'
            . esc_url(admin_url('admin-post.php'))
            . '" style="display:inline-block;">';

        echo '<input type="hidden" name="action" value="mailrecord_delete_email">';

        printf(
            '<input type="hidden" name="email_log_id" value="%d">',
            absint($email_log_id)
        );

        wp_nonce_field(
            'mailrecord_delete_email_' . absint($email_log_id)
        );

        $confirmation_message = esc_js(
            __(
                'Are you sure you want to delete this email log? This action cannot be undone.',
                'mailrecord'
            )
        );

        printf(
            '<button type="submit" class="button button-link-delete" onclick="%s">%s</button>',
            esc_attr(
                "return confirm('" . $confirmation_message . "');"
            ),
            esc_html__('Delete', 'mailrecord')
        );

        echo '</form>';
    }

    /**
     * Safely display a short recipient summary.
     *
     * @param array $recipients Recipient addresses.
     * @return void
     */
    private function render_recipient_summary($recipients)
    {

        $displayed = array();

        foreach ($recipients as $recipient) {

            if (
                !is_string($recipient) ||
                !is_email($recipient)
            ) {
                continue;
            }

            $displayed[] = $recipient;
        }

        if (empty($displayed)) {

            esc_html_e('Unavailable', 'mailrecord');

            return;
        }

        $visible_recipients = array_slice(
            $displayed,
            0,
            3
        );

        echo esc_html(
            implode(', ', $visible_recipients)
        );

        if (count($displayed) > 3) {
            printf(
                ' %s',
                esc_html(
                    sprintf(
                        __('+%d more', 'mailrecord'),
                        count($displayed) - 3
                    )
                )
            );
        }
    }

    /**
     * Render email logs pagination.
     *
     * @param array $filters Current filters.
     * @param int   $total_pages Total pages.
     * @return void
     */
    private function render_pagination(
        $filters,
        $total_pages
    ) {

        $base_url = add_query_arg(
            array(
                'page' => self::PAGE_SLUG,
                'mailrecord_email_search' => $filters['search'],
                'mailrecord_email_status' => $filters['status'],
                'mailrecord_email_date_from' => $filters['date_from'],
                'mailrecord_email_date_to' => $filters['date_to'],
                'paged' => '%#%',
            ),
            admin_url('admin.php')
        );

        $pagination = paginate_links(
            array(
                'base' => $base_url,
                'format' => '',
                'current' => $filters['page'],
                'total' => $total_pages,
                'type' => 'list',
                'prev_text' => __('Previous', 'mailrecord'),
                'next_text' => __('Next', 'mailrecord'),
            )
        );

        if ($pagination) {

            echo '<div class="tablenav">';
            echo '<div class="tablenav-pages">';

            echo wp_kses_post($pagination);

            echo '</div>';
            echo '</div>';
        }
    }
}