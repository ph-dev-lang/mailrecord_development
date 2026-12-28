<?php
/**
 * MailRecord Submissions Controller
 *
 * Displays, searches, filters and manages recorded submissions.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class SubmissionsController
{

    /**
     * Admin page slug.
     */
    const PAGE_SLUG = 'mailrecord-submissions';

    /**
     * Submission detail page slug.
     */
    const DETAIL_PAGE_SLUG = 'mailrecord-submission-detail';

    /**
     * Number of submissions per page.
     */
    const PER_PAGE = 20;

    /**
     * Render the submissions administration page.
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

        $query = new \MailRecord\Submissions\SubmissionQuery();

        $total_submissions = $query->count($filters);

        $submissions = $query->get_many(
            array_merge(
                $filters,
                array(
                    'per_page' => self::PER_PAGE,
                    'page' => $filters['page'],
                    'orderby' => 'submitted_at',
                    'order' => 'DESC',
                )
            )
        );

        $total_pages = (int) ceil(
            $total_submissions / self::PER_PAGE
        );

        echo '<div class="wrap mailrecord-submissions">';

        echo '<h1>' . esc_html__(
            'All Submissions',
            'mailrecord'
        ) . '</h1>';

        printf(
            '<p>%s %s</p>',
            esc_html__(
                'Total recorded submissions:',
                'mailrecord'
            ),
            esc_html(
                number_format_i18n($total_submissions)
            )
        );

        $this->render_export_button();

        $this->render_filters($filters);

        $this->render_bulk_actions();

        $this->render_table($submissions);

        if ($total_pages > 1) {
            $this->render_pagination(
                $filters,
                $total_pages
            );
        }

        echo '</div>';
    }

    /**
     * Render CSV export button.
     *
     * @return void
     */
    private function render_export_button()
    {

        $export_url = wp_nonce_url(
            admin_url(
                'admin-post.php?action=mailrecord_export_submissions'
            ),
            'mailrecord_export_submissions'
        );

        echo '<p>';

        printf(
            '<a class="button button-primary" href="%s">%s</a>',
            esc_url($export_url),
            esc_html__(
                'Export All Submissions (CSV)',
                'mailrecord'
            )
        );

        echo '</p>';
    }

    /**
     * Retrieve and sanitize submission filters.
     *
     * @return array
     */
    private function get_filters()
    {

        $search = '';

        if (
            isset($_GET['mailrecord_search']) &&
            is_string($_GET['mailrecord_search'])
        ) {
            $search = sanitize_text_field(
                wp_unslash($_GET['mailrecord_search'])
            );

            // Keep search input bounded to avoid unnecessarily large queries.
            $search = substr($search, 0, 200);
        }

        $source_plugin = '';

        if (
            isset($_GET['mailrecord_source']) &&
            is_string($_GET['mailrecord_source'])
        ) {
            $source_plugin = sanitize_key(
                wp_unslash($_GET['mailrecord_source'])
            );
        }

        // Only allow the integrations supported by this version.
        $allowed_sources = array(
            'contact-form-7',
            'metform',
        );

        if (
            !empty($source_plugin) &&
            !in_array($source_plugin, $allowed_sources, true)
        ) {
            $source_plugin = '';
        }

        $submission_status = '';

        if (
            isset($_GET['mailrecord_status']) &&
            is_string($_GET['mailrecord_status'])
        ) {
            $submission_status = sanitize_key(
                wp_unslash($_GET['mailrecord_status'])
            );
        }

        $allowed_statuses = array(
            'received',
            'pending',
            'spam',
            'failed',
        );

        if (
            !in_array(
                $submission_status,
                $allowed_statuses,
                true
            )
        ) {
            $submission_status = '';
        }

        $page = 1;

        if (
            isset($_GET['paged']) &&
            (is_string($_GET['paged']) || is_numeric($_GET['paged']))
        ) {
            $page = absint(wp_unslash($_GET['paged']));
        }

        if (0 === $page) {
            $page = 1;
        }

        // Avoid extreme page numbers being passed into database pagination.
        $page = min($page, 100000);

        return array(
            'search' => $search,
            'source_plugin' => $source_plugin,
            'submission_status' => $submission_status,
            'page' => $page,
        );
    }

    /**
     * Render search and filter form.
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
            '<input type="search" name="mailrecord_search" value="%s" placeholder="%s" class="regular-text">',
            esc_attr($filters['search']),
            esc_attr__(
                'Search form name or ID...',
                'mailrecord'
            )
        );

        // Source plugin filter.
        echo '<select name="mailrecord_source">';

        echo '<option value="">';
        esc_html_e('All Form Plugins', 'mailrecord');
        echo '</option>';

        $sources = array(
            'contact-form-7' => 'Contact Form 7',
            'metform' => 'MetForm',
        );

        foreach ($sources as $slug => $name) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($slug),
                selected(
                    $filters['source_plugin'],
                    $slug,
                    false
                ),
                esc_html($name)
            );
        }

        echo '</select>';

        // Submission status filter.
        echo '<select name="mailrecord_status">';

        echo '<option value="">';
        esc_html_e('All Statuses', 'mailrecord');
        echo '</option>';

        $statuses = array(
            'received' => __('Received', 'mailrecord'),
            'pending' => __('Pending', 'mailrecord'),
            'spam' => __('Spam', 'mailrecord'),
            'failed' => __('Failed', 'mailrecord'),
        );

        foreach ($statuses as $status => $label) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($status),
                selected(
                    $filters['submission_status'],
                    $status,
                    false
                ),
                esc_html($label)
            );
        }

        echo '</select>';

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
     * Render bulk action controls.
     *
     * @return void
     */
    private function render_bulk_actions()
    {

        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<form id="mailrecord-bulk-submissions-form" method="post" action="'
            . esc_url(admin_url('admin-post.php'))
            . '">';

        echo '<input type="hidden" name="action" value="mailrecord_bulk_delete_submissions">';

        wp_nonce_field(
            'mailrecord_bulk_delete_submissions'
        );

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

        echo '<button type="submit" class="button" onclick="return confirm(';

        echo esc_attr(
            "'" . esc_js(
                __(
                    'Are you sure you want to delete the selected submissions? Related email logs will be preserved.',
                    'mailrecord'
                )
            ) . "')"
        );

        echo ');">';

        esc_html_e('Apply', 'mailrecord');

        echo '</button>';

        echo '</div>';

        echo '<br class="clear">';

        echo '</div>';

        echo '</form>';
    }

    /**
     * Render submissions table.
     *
     * @param array $submissions Submission records.
     * @return void
     */
    private function render_table($submissions)
    {

        echo '<table class="wp-list-table widefat fixed striped">';

        echo '<thead><tr>';

        echo '<th scope="col" class="check-column">';

        echo '<input type="checkbox" id="mailrecord-select-all-submissions" title="'
            . esc_attr__(
                'Select all submissions on this page',
                'mailrecord'
            )
            . '">';

        echo '</th>';

        $columns = array(
            'id' => __('ID', 'mailrecord'),
            'source' => __('Form Plugin', 'mailrecord'),
            'form' => __('Form Name', 'mailrecord'),
            'status' => __('Status', 'mailrecord'),
            'submitted' => __('Submitted At', 'mailrecord'),
            'actions' => __('Actions', 'mailrecord'),
        );

        foreach ($columns as $column) {
            printf(
                '<th scope="col">%s</th>',
                esc_html($column)
            );
        }

        echo '</tr></thead>';

        echo '<tbody>';

        if (empty($submissions)) {

            echo '<tr><td colspan="7">';

            esc_html_e(
                'No submissions found.',
                'mailrecord'
            );

            echo '</td></tr>';

        } else {

            foreach ($submissions as $submission) {
                $this->render_submission_row($submission);
            }
        }

        echo '</tbody>';

        echo '</table>';

        // Select-all behavior.
        echo '<script>
        document.addEventListener("DOMContentLoaded", function () {
            var selectAll = document.getElementById("mailrecord-select-all-submissions");

            if (!selectAll) {
                return;
            }

            selectAll.addEventListener("change", function () {
                var checkboxes = document.querySelectorAll(".mailrecord-submission-checkbox");

                checkboxes.forEach(function (checkbox) {
                    checkbox.checked = selectAll.checked;
                });
            });
        });
        </script>';
    }

    /**
     * Render one submission row.
     *
     * @param array $submission Submission record.
     * @return void
     */
    private function render_submission_row($submission)
    {

        $id = isset($submission['id'])
            ? absint($submission['id'])
            : 0;

        $source = isset($submission['source_plugin']) && is_scalar($submission['source_plugin'])
            ? (string) $submission['source_plugin']
            : '';

        $form_name = isset($submission['form_name']) && is_scalar($submission['form_name'])
            ? (string) $submission['form_name']
            : '';

        $form_id = isset($submission['form_id']) && is_scalar($submission['form_id'])
            ? (string) $submission['form_id']
            : '';

        $status = isset($submission['submission_status']) && is_scalar($submission['submission_status'])
            ? sanitize_key((string) $submission['submission_status'])
            : '';

        $submitted_at = isset($submission['submitted_at']) && is_scalar($submission['submitted_at'])
            ? (string) $submission['submitted_at']
            : '';

        if ('' === $form_name) {
            $form_name = $form_id;
        }

        $formatted_date = '';

        if (
            '' !== $submitted_at &&
            false !== strtotime($submitted_at)
        ) {
            $formatted_date = mysql2date(
                get_option('date_format') . ' '
                . get_option('time_format'),
                $submitted_at
            );
        }

        $detail_url = add_query_arg(
            array(
                'page' => self::DETAIL_PAGE_SLUG,
                'id' => $id,
            ),
            admin_url('admin.php')
        );

        echo '<tr>';

        // Selection checkbox.
        echo '<th scope="row" class="check-column">';

        printf(
            '<input type="checkbox" class="mailrecord-submission-checkbox" form="mailrecord-bulk-submissions-form" name="submission_ids[]" value="%d">',
            $id
        );

        echo '</th>';

        printf(
            '<td>%s</td>',
            esc_html($id)
        );

        printf(
            '<td>%s</td>',
            esc_html($this->get_source_name($source))
        );

        echo '<td>';

        echo esc_html($form_name);

        echo '<p style="margin:5px 0 0;">';

        printf(
            '<a href="%s">%s</a>',
            esc_url($detail_url),
            esc_html__(
                'View Details',
                'mailrecord'
            )
        );

        echo '</p>';

        echo '</td>';

        printf(
            '<td>%s</td>',
            esc_html(ucfirst($status))
        );

        printf(
            '<td>%s</td>',
            esc_html($formatted_date)
        );

        // Individual deletion.
        echo '<td>';

        $this->render_delete_form($id);

        echo '</td>';

        echo '</tr>';
    }

    /**
     * Render individual deletion form.
     *
     * @param int $submission_id Submission ID.
     * @return void
     */
    private function render_delete_form($submission_id)
    {

        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<form method="post" action="'
            . esc_url(admin_url('admin-post.php'))
            . '" style="display:inline-block;">';

        echo '<input type="hidden" name="action" value="mailrecord_delete_submission">';

        printf(
            '<input type="hidden" name="submission_id" value="%d">',
            absint($submission_id)
        );

        wp_nonce_field(
            'mailrecord_delete_submission_' . absint($submission_id)
        );

        $confirmation_message = esc_js(
            __(
                'Are you sure you want to delete this submission? Associated email logs will be preserved.',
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
     * Get form plugin display name.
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

        return sanitize_text_field($source_plugin);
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
                'mailrecord_search' => $filters['search'],
                'mailrecord_source' => $filters['source_plugin'],
                'mailrecord_status' => $filters['submission_status'],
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