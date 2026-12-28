<?php
/**
 * MailRecord Failed Emails Controller
 *
 * Displays and filters email attempts reported as failed.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class FailedEmailsController
{

    /**
     * Failed Emails admin page slug.
     *
     * @var string
     */
    const PAGE_SLUG = 'mailrecord-failed-emails';

    /**
     * Number of records per page.
     *
     * @var int
     */
    const PER_PAGE = 20;

    /**
     * Render the failed emails administration page.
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

        // Always restrict this page to failed email records.
        $query_args = array(
            'status' => 'failed',
            'search' => $filters['search'],
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
        );

        $total_emails = $query->count($query_args);


        $total_pages = (int) ceil(
            $total_emails / self::PER_PAGE
        );

        $filters['page'] = $total_pages > 0
            ? min($filters['page'], $total_pages)
            : 1;

        $emails = $query->get_many(
            array_merge(
                $query_args,
                array(
                    'per_page' => self::PER_PAGE,
                    'page' => $filters['page'],
                    'orderby' => 'attempted_at',
                    'order' => 'DESC',
                )
            )
        );

        echo '<div class="wrap mailrecord-failed-emails">';

        echo '<h1>' . esc_html__(
            'Failed Emails',
            'mailrecord'
        ) . '</h1>';

        echo '<p>' . esc_html__(
            'Review outgoing email attempts that WordPress reported as failed.',
            'mailrecord'
        ) . '</p>';

        printf(
            '<p><strong>%s %s</strong></p>',
            esc_html__(
                'Total failed emails:',
                'mailrecord'
            ),
            esc_html(
                number_format_i18n($total_emails)
            )
        );

        $this->render_filters($filters);

        $this->render_bulk_actions();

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
     * Retrieve and sanitize search and date filters.
     *
     * @return array
     */
    private function get_filters()
    {

        $search = '';

        if (
            isset($_GET['mailrecord_failed_search']) &&
            is_string($_GET['mailrecord_failed_search'])
        ) {

            $search = sanitize_text_field(
                wp_unslash($_GET['mailrecord_failed_search'])
            );

            $search = function_exists('mb_substr')
                ? mb_substr($search, 0, 200)
                : substr($search, 0, 200);
        }

        $date_from = $this->get_date_filter(
            'mailrecord_failed_date_from'
        );

        $date_to = $this->get_date_filter(
            'mailrecord_failed_date_to'
        );

        if ('' !== $date_from && '' !== $date_to && $date_from > $date_to) {
            $date_from = '';
            $date_to = '';
        }

        $page = 1;
        if (isset($_GET['paged']) && is_scalar($_GET['paged'])) {
            $page = max(1, min(absint(wp_unslash($_GET['paged'])), 100000));
        }

        return array(
            'search' => $search,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'page' => $page,
        );
    }

    /**
     * Retrieve and validate a date filter.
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
     * Render the failed email search form.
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
            '<input type="search" name="mailrecord_failed_search" value="%s" placeholder="%s" class="regular-text">',
            esc_attr($filters['search']),
            esc_attr__(
                'Search sender, recipient or subject...',
                'mailrecord'
            )
        );

        printf(
            '<input type="date" name="mailrecord_failed_date_from" value="%s" aria-label="%s">',
            esc_attr($filters['date_from']),
            esc_attr__('Start date', 'mailrecord')
        );

        printf(
            '<input type="date" name="mailrecord_failed_date_to" value="%s" aria-label="%s">',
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
     * Render bulk deletion controls for failed emails.
     *
     * @return void
     */
    private function render_bulk_actions()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<form id="mailrecord-bulk-failed-emails-form" method="post" action="'
            . esc_url(admin_url('admin-post.php'))
            . '">';

        echo '<input type="hidden" name="action" value="mailrecord_bulk_delete_failed_emails">';

        wp_nonce_field('mailrecord_bulk_delete_failed_emails');

        echo '<div class="tablenav top" style="margin:10px 0;">';
        echo '<div class="alignleft actions">';
        echo '<select name="bulk_action" required>';
        echo '<option value="">';
        esc_html_e('Bulk Actions', 'mailrecord');
        echo '</option>';
        echo '<option value="delete">';
        esc_html_e('Delete Selected', 'mailrecord');
        echo '</option>';
        echo '</select>';

        $confirmation_message = esc_js(
            __('Permanently delete the selected failed email logs? This action cannot be undone.', 'mailrecord')
        );

        printf(
            "<button type=\"submit\" class=\"button\" onclick=\"return confirm('%s');\">%s</button>",
            $confirmation_message,
            esc_html__('Apply', 'mailrecord')
        );

        echo '</div><br class="clear"></div></form>';
    }

    /**
     * Render the failed email records table.
     *
     * @param array $emails Email records.
     * @return void
     */
    private function render_table($emails)
    {

        echo '<table class="wp-list-table widefat fixed striped">';

        echo '<thead><tr>';

        echo '<th scope="col" class="check-column">';
        echo '<input type="checkbox" id="mailrecord-select-all-failed-emails" title="'
            . esc_attr__(
                'Select all failed emails on this page',
                'mailrecord'
            )
            . '">';
        echo '</th>';

        $columns = array(
            __('ID', 'mailrecord'),
            __('Sender', 'mailrecord'),
            __('Recipients', 'mailrecord'),
            __('Subject', 'mailrecord'),
            __('Error Message', 'mailrecord'),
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

        if (!is_array($emails) || empty($emails)) {

            echo '<tr><td colspan="8">';

            esc_html_e(
                'No failed email records found.',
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

        echo '<script>
        document.addEventListener("DOMContentLoaded", function () {
            var selectAll = document.getElementById("mailrecord-select-all-failed-emails");
            if (!selectAll) { return; }

            var checkboxes = document.querySelectorAll(".mailrecord-failed-email-checkbox");
            selectAll.addEventListener("change", function () {
                checkboxes.forEach(function (checkbox) { checkbox.checked = selectAll.checked; });
            });

            checkboxes.forEach(function (checkbox) {
                checkbox.addEventListener("change", function () {
                    selectAll.checked = checkboxes.length > 0 && Array.from(checkboxes).every(function (item) { return item.checked; });
                });
            });
        });
        </script>';
    }

    /**
     * Render one failed email record.
     *
     * @param array $email Email database record.
     * @return void
     */
    private function render_email_row($email)
    {

        $id = isset($email['id'])
            ? absint($email['id'])
            : 0;

        $sender = isset($email['sender']) && is_scalar($email['sender'])
            ? (string) $email['sender']
            : '';

        $subject = isset($email['subject']) && is_scalar($email['subject'])
            ? (string) $email['subject']
            : '';

        $error_message = isset($email['error_message']) && is_scalar($email['error_message'])
            ? (string) $email['error_message']
            : '';

        $attempted_at = isset($email['attempted_at']) && is_scalar($email['attempted_at'])
            ? (string) $email['attempted_at']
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
                $recipients = array_values($decoded);
            }
        }

        $formatted_date = '';

        if (
            '' !== $attempted_at &&
            preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $attempted_at)
        ) {

            $formatted_date = mysql2date(
                get_option('date_format') . ' '
                . get_option('time_format'),
                $attempted_at
            );
        }

        echo '<tr>';

        echo '<th scope="row" class="check-column">';
        printf(
            '<input type="checkbox" class="mailrecord-failed-email-checkbox" form="mailrecord-bulk-failed-emails-form" name="email_log_ids[]" value="%d">',
            $id
        );
        echo '</th>';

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

        $error_message = function_exists('mb_substr')
            ? mb_substr($error_message, 0, 2000)
            : substr($error_message, 0, 2000);

        printf(
            '<td>%s</td>',
            esc_html(
                '' !== $error_message
                ? $error_message
                : __('No error message available.', 'mailrecord')
            )
        );

        printf(
            '<td>%s</td>',
            esc_html($formatted_date)
        );

        // Render the secure deletion action.
        echo '<td>';

        $this->render_delete_form($id);

        echo '</td>';

        echo '</tr>';
    }

    /**
     * Render a secure delete form for a failed email.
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
                'Are you sure you want to delete this failed email log? This action cannot be undone.',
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
     * Safely display recipient addresses.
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
     * Render pagination.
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
                'mailrecord_failed_search' => $filters['search'],
                'mailrecord_failed_date_from' => $filters['date_from'],
                'mailrecord_failed_date_to' => $filters['date_to'],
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